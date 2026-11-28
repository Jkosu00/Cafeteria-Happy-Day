<?php

namespace App\Services\Operacion;

use App\Models\CaseFile;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class Kardex
{
    public function usable(CaseFile $case, int $item, string $date): Builder
    {
        return DB::table('stock_lots')->where('case_id',$case->id)->where('item_id',$item)
            ->where('received_on','<=',$date)->where('quantity','>',0)->whereNull('blocked_at')
            ->where(fn($q)=>$q->whereNull('expires_on')->orWhere('expires_on','>=',$date));
    }

    public function receive(CaseFile $case, int $actor, int $item, int $location, string $quantity, int $value, string $date,
        string $kind, string $reference, array $details = []): int
    {
        $this->item($case,$item);
        $this->location($case,$location);
        $lot=DB::table('stock_lots')->insertGetId([
            'case_id'=>$case->id,'item_id'=>$item,'location_id'=>$location,'quantity'=>$quantity,'value'=>$value,'received_on'=>$date,
        ]+$details);
        $this->move($case,$actor,$item,$lot,$date,$quantity,$value,$kind,$reference);
        return $lot;
    }

    public function take(CaseFile $case, int $actor, int $item, string $quantity, string $date, string $kind, string $reference,
        ?int $location = null, ?int $selectedLot = null): array
    {
        $catalog=$this->item($case,$item);
        $lots=$this->usable($case,$item,$date)->where('ownership','own')
            ->when($location,fn($q)=>$q->where('location_id',$location))
            ->when($selectedLot,fn($q)=>$q->where('id',$selectedLot))
            ->orderByRaw('expires_on NULLS LAST')->orderBy('received_on')->orderBy('id')->lockForUpdate()->get();
        $remaining=$quantity;
        $allocations=[];
        foreach ($lots as $lot) {
            if (bccomp($remaining,'0',4)===0) break;
            $out=bccomp($remaining,$lot->quantity,4)<=0 ? $remaining : $lot->quantity;
            $cost=$this->remove($case,$actor,$lot,$out,$date,$kind,$reference);
            $provisional=$lot->preparation_id && DB::table('stock_preparations')->where('id',$lot->preparation_id)->whereNull('conversion_cost')->exists();
            $allocations[]=['lot'=>$lot->id,'item'=>$item,'location'=>$lot->location_id,'quantity'=>$out,'cost'=>$cost,
                'provisional'=>(bool)$provisional,'inferred'=>$selectedLot===null && $lots->count()>1];
            $remaining=bcsub($remaining,$out,4);
        }
        if (bccomp($remaining,'0',4)>0) {
            throw ValidationException::withMessages(['stock'=>'Revisa existencia de '.$catalog->name.'. Falta '.$remaining.' '.$catalog->unit.'.']);
        }
        return $allocations;
    }

    public function remove(CaseFile $case,int $actor,object $lot,string $quantity,string $date,string $kind,string $reference,?string $note=null): int
    {
        abort_if(bccomp($quantity,$lot->quantity,4)>0 || bccomp($quantity,'0',4)<=0,409,'La partida cambió. Revisa su saldo.');
        $cost=Dinero::fraction((int)$lot->value,$quantity,$lot->quantity);
        DB::table('stock_lots')->where('id',$lot->id)->update([
            'quantity'=>bcsub($lot->quantity,$quantity,4),'value'=>$lot->value-$cost,
        ]);
        $this->move($case,$actor,$lot->item_id,$lot->id,$date,bcsub('0',$quantity,4),-$cost,$kind,$reference,$note);
        return $cost;
    }

    public function move(CaseFile $case,int $actor,int $item,int $lot,string $date,string $quantity,int $value,string $kind,string $reference,?string $note=null): void
    {
        DB::table('stock_moves')->insert([
            'case_id'=>$case->id,'item_id'=>$item,'lot_id'=>$lot,'user_id'=>$actor,'occurred_on'=>$date,
            'quantity'=>$quantity,'value'=>$value,'kind'=>$kind,'reference'=>$reference,'note'=>$note,
        ]);
    }

    public function item(CaseFile $case, int $id): object
    {
        $item=DB::table('stock_items')->where('case_id',$case->id)->find($id);
        abort_unless($item,404);
        return $item;
    }

    public function location(CaseFile $case, int $id): object
    {
        $location=DB::table('stock_locations')->where('case_id',$case->id)->find($id);
        abort_unless($location,404);
        return $location;
    }

    public function lot(CaseFile $case,int $id): object
    {
        $lot=DB::table('stock_lots')->where('case_id',$case->id)->lockForUpdate()->find($id);
        abort_unless($lot,404);
        return $lot;
    }

    public function block(CaseFile $case,int $actor,int $id,string $reason): void
    {
        DB::transaction(function() use($case,$actor,$id,$reason){
            CaseFile::query()->lockForUpdate()->findOrFail($case->id);
            $lot=$this->lot($case,$id);
            $seen=[$id=>true];
            $frontier=[$id];
            while ($frontier) {
                $prepared=DB::table('stock_preparations')->where('case_id',$case->id)
                    ->where(fn($q)=>collect($frontier)->each(fn($source)=>$q->orWhereJsonContains('sources',[['lot'=>$source]])))->pluck('id');
                $linked=DB::table('stock_lots')->where('case_id',$case->id)
                    ->where(fn($q)=>$q->whereIn('origin_id',$frontier)->orWhereIn('preparation_id',$prepared))->pluck('id');
                $frontier=$linked->reject(fn($child)=>isset($seen[$child]))->values()->all();
                foreach($frontier as $child) $seen[$child]=true;
            }
            $lots=DB::table('stock_lots')->whereIn('id',array_keys($seen))->whereNull('blocked_at')->get();
            foreach($lots as $affected) {
                DB::table('stock_lots')->where('id',$affected->id)->update(['blocked_at'=>now()]);
                $this->move($case,$actor,$affected->item_id,$affected->id,today()->toDateString(),'0',0,'blocked','BLQ-'.$lot->id,$reason);
            }
        },3);
    }
}
