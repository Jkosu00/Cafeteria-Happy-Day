<?php

namespace App\Services\Operacion;

use App\Models\CaseFile;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class Kardex
{
    public const LOT_STATES = [
        'available' => 'Disponible', 'soon' => 'Próxima a vencer', 'expired' => 'Vencida',
        'blocked' => 'Inmovilizada', 'future' => 'Recepción futura',
        'consignment' => 'En consignación', 'empty' => 'Sin saldo',
    ];

    public function fitOn(object $lot, string $date): bool
    {
        return $lot->received_on <= $date && !$lot->blocked_at
            && ($lot->expires_on === null || $lot->expires_on >= $date);
    }

    public function lotsWithStatus(CaseFile $case, string $date): Builder
    {
        $soon = \Illuminate\Support\Carbon::parse($date)->addDays(3)->toDateString();

        return DB::table('stock_lots as r')->where('r.case_id', $case->id)
            ->select('r.*')->selectRaw("CASE
                WHEN r.blocked_at IS NOT NULL THEN 'blocked'
                WHEN r.quantity <= 0 THEN 'empty'
                WHEN r.expires_on < ? THEN 'expired'
                WHEN r.received_on > ? THEN 'future'
                WHEN r.expires_on <= ? THEN 'soon'
                WHEN r.ownership <> 'own' THEN 'consignment'
                ELSE 'available' END AS lot_status", [$date, $date, $soon]);
    }

    public function usable(CaseFile $case, ?int $item, string $date): Builder
    {
        return DB::table('stock_lots')->where('case_id',$case->id)
            ->when($item !== null, fn ($query) => $query->where('item_id', $item))
            ->where('received_on','<=',$date)->where('quantity','>',0)->whereNull('blocked_at')
            ->where(fn($q)=>$q->whereNull('expires_on')->orWhere('expires_on','>=',$date));
    }

    public function freeLots(CaseFile $case, ?int $item, string $date): Builder
    {
        $held = $this->reserved($case)->groupBy('r.lot_id')->selectRaw('r.lot_id, SUM(r.quantity) AS held');
        return $this->usable($case, $item, $date)->leftJoinSub($held, 'h', 'h.lot_id', '=', 'stock_lots.id')
            ->where('ownership', 'own')->whereRaw('quantity > COALESCE(held, 0)')
            ->select('stock_lots.*')->selectRaw('quantity - COALESCE(held, 0) AS free_quantity');
    }

    public function reserved(CaseFile $case): Builder
    {
        return DB::table('order_reservations as r')->join('customer_orders as o', 'o.id', '=', 'r.order_id')
            ->where('o.case_id', $case->id)->whereIn('o.status', ['confirmed', 'preparing', 'ready'])
            ->where('o.expires_at', '>', now());
    }

    public function fefo(CaseFile $case, int $item, string $date): Builder
    {
        return $this->freeLots($case, $item, $date)->orderByRaw('expires_on NULLS LAST')
            ->orderBy('received_on')->orderBy('stock_lots.id')->lock('for update of stock_lots');
    }

    public function receive(CaseFile $case, int $actor, int $item, int $location, string $quantity, int $value, string $date,
        string $kind, string $reference, array $details = []): int
    {
        $this->item($case,$item);
        $this->location($case,$location);
        if (in_array($kind, ['receipt', 'production'], true) && isset($details['expires_on']) && $details['expires_on'] < $date) {
            $field = $kind === 'receipt' ? 'lines' : 'expires_on';
            throw ValidationException::withMessages([$field => 'El vencimiento no puede ser anterior a la fecha de entrada.']);
        }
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
        $lots=$this->fefo($case,$item,$date)
            ->when($location,fn($q)=>$q->where('location_id',$location))
            ->when($selectedLot,fn($q)=>$q->where('id',$selectedLot))
            ->get();
        $remaining=$quantity;
        $allocations=[];
        foreach ($lots as $lot) {
            if (bccomp($remaining,'0',4)===0) break;
            $out=bccomp($remaining,$lot->free_quantity,4)<=0 ? $remaining : $lot->free_quantity;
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
        $held = $this->reserved($case)->where('r.lot_id',$lot->id)->sum('r.quantity');
        abort_if(bccomp($quantity, bcsub($lot->quantity, (string)$held, 4), 4)>0,409,'La cantidad está reservada para un pedido.');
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

    public function relatedLots(CaseFile $case, int $lot, bool $upstream = false): array
    {
        [$start, $end] = $upstream ? ['child', 'parent'] : ['parent', 'child'];
        // UNION keeps each lot once, including when old data contains a cycle.
        $rows = DB::select("WITH RECURSIVE edges(parent, child) AS (
            SELECT origin_id, id FROM stock_lots WHERE case_id = ? AND origin_id IS NOT NULL
            UNION
            SELECT (source->>'lot')::bigint, l.id
            FROM stock_lots l JOIN stock_preparations p ON p.id = l.preparation_id AND p.case_id = l.case_id
            CROSS JOIN LATERAL jsonb_array_elements(p.sources::jsonb) source
            WHERE l.case_id = ?
        ), reachable(id) AS (
            SELECT id FROM stock_lots WHERE case_id = ? AND id = ?
            UNION
            SELECT e.{$end} FROM reachable r JOIN edges e ON e.{$start} = r.id
        ) SELECT l.id FROM reachable r JOIN stock_lots l ON l.id = r.id WHERE l.case_id = ? ORDER BY l.id",
            [$case->id, $case->id, $case->id, $lot, $case->id]);

        return array_map(fn ($row) => (int) $row->id, $rows);
    }

    public function block(CaseFile $case,int $actor,int $id,string $reason): void
    {
        DB::transaction(function() use($case,$actor,$id,$reason){
            CaseFile::query()->lockForUpdate()->findOrFail($case->id);
            $lot=$this->lot($case,$id);
            $lots=DB::table('stock_lots')->whereIn('id', $this->relatedLots($case, $id))->whereNull('blocked_at')->get();
            foreach($lots as $affected) {
                DB::table('stock_lots')->where('id',$affected->id)->update(['blocked_at'=>now()]);
                $this->move($case,$actor,$affected->item_id,$affected->id,today()->toDateString(),'0',0,'blocked','BLQ-'.$lot->id,$reason);
            }
        },3);
    }
}
