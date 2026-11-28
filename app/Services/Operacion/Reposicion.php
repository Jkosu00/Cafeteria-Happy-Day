<?php

namespace App\Services\Operacion;

use App\Models\CaseFile;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class Reposicion
{
    public function __construct(private Kardex $stock,private Compras $orders) {}

    public static function calculate(string $daily,int $days,string $safety,string $available,string $onTime,string $pack): array
    {
        $forecast=bcmul($daily,(string)$days,4);
        $gap=bcsub(bcsub(bcadd($forecast,$safety,4),$available,4),$onTime,4);
        $need=bccomp($gap,'0',4)>0 ? $gap : '0.0000';
        $packs=(int) bcdiv($need,$pack,0);
        if (bccomp(bcmul((string)$packs,$pack,4),$need,4)<0) ++$packs;
        return ['forecast'=>$forecast,'need'=>$need,'packs'=>$packs,'proposed'=>bcmul((string)$packs,$pack,4)];
    }

    public function save(CaseFile $case,int $actor,array $data): int
    {
        return DB::transaction(function() use($case,$actor,$data){
            CaseFile::query()->lockForUpdate()->findOrFail($case->id);
            $item=$this->stock->item($case,$data['item']);
            abort_unless($item->active && $item->policy!=='none',409);
            $supplier=DB::table('stock_suppliers')->where('case_id',$case->id)->where('active',true)->find($data['supplier']);
            abort_unless($supplier,404);
            $today=today()->toDateString();
            $coverage=CarbonImmutable::parse($data['end']);
            $arrival=CarbonImmutable::parse($data['arrival']);
            $days=(int)today()->diffInDays($coverage);
            abort_unless($days>=1 && $days<=90 && $arrival->lte($coverage),422,'Selecciona una cobertura entre 1 y 90 días y una llegada a tiempo.');
            $sample=null;
            if(($data['method'] ?? 'manual')==='preparations'){
                $sample=$this->fromPreparations($case,$item->id,$data,$days,$today);
                $data['daily']=$sample['daily'];
            }
            if(!isset($data['daily'])) throw ValidationException::withMessages(['daily'=>'Indica consumo diario o usa el rendimiento de tandas comparables.']);
            $lots=$this->stock->usable($case,$item->id,$today)->where('ownership','own')
                ->orderByRaw('expires_on NULLS LAST')->orderBy('received_on')->orderBy('id')
                ->get(['id','quantity','expires_on']);
            $usable=(string)$lots->sum('quantity');
            $available=bcsub($usable,$data['reserved'] ?? '0',4);
            if(bccomp($available,'0',4)<0) $available='0.0000';
            $incoming=DB::table('stock_orders as o')->join('stock_order_lines as l','l.order_id','=','o.id')
                ->where('o.case_id',$case->id)->where('l.item_id',$item->id)->whereIn('o.status',['approved','partial','draft'])
                ->where('o.expected_on','>=',$today)->whereColumn('l.accepted','<','l.quantity')->orderBy('o.expected_on')
                ->selectRaw('o.id,o.status,o.expected_on,(l.quantity-l.accepted)*l.factor AS quantity')->get();
            $commitments=$incoming->whereIn('status',['approved','partial'])->values();
            $pendingApproval=$incoming->where('status','draft')->values();
            $onTime='0.0000';
            foreach($commitments as $order) if($order->expected_on<=$data['end']) $onTime=bcadd($onTime,$order->quantity,4);
            $calculation=self::calculate($data['daily'],$days,$data['safety'],$available,$onTime,$item->pack);
            $projections=[];
            $remaining=$lots->map(fn($lot)=>['id'=>$lot->id,'remaining'=>$lot->quantity,'expiry'=>$lot->expires_on])->all();
            if(bccomp($data['reserved'] ?? '0','0',4)>0) {
                $held=$data['reserved'];
                foreach($remaining as &$lot){
                    $out=bccomp($held,$lot['remaining'],4)<0 ? $held : $lot['remaining'];
                    $lot['remaining']=bcsub($lot['remaining'],$out,4);
                    $held=bcsub($held,$out,4);
                }
                unset($lot);
            }
            foreach($commitments->where('expected_on',$today) as $expectedToday) {
                $remaining[]=['id'=>null,'remaining'=>$expectedToday->quantity,'expiry'=>null];
            }
            $firstShortage=null;
            $projectedMissing='0.0000';
            $balance='0.0000';
            for($offset=1;$offset<=$days;$offset++){
                $date=today()->addDays($offset)->toDateString();
                foreach($commitments->where('expected_on',$date) as $incoming) $remaining[]=['id'=>null,'remaining'=>$incoming->quantity,'expiry'=>null];
                $remaining=array_values(array_filter($remaining,fn($bucket)=>$bucket['expiry']===null || $bucket['expiry']>=$date));
                $demand=$data['daily'];
                foreach($remaining as &$bucket){
                    $use=bccomp($demand,$bucket['remaining'],4)<0 ? $demand : $bucket['remaining'];
                    $bucket['remaining']=bcsub($bucket['remaining'],$use,4);
                    $demand=bcsub($demand,$use,4);
                }
                unset($bucket);
                if(bccomp($demand,'0',4)>0) {
                    $firstShortage??=$date;
                    $projectedMissing=bcadd($projectedMissing,$demand,4);
                }
                $balance=static::sum($remaining);
                $projections[]=['date'=>$date,'balance'=>$balance,'uncovered'=>$demand];
            }
            $projectedNeed=bcsub(bcadd($projectedMissing,$data['safety'],4),$balance,4);
            if(bccomp($projectedNeed,$calculation['need'],4)>0){
                $adjusted=self::calculate($projectedNeed,1,'0','0','0',$item->pack);
                $calculation['need']=$adjusted['need'];
                $calculation['packs']=$adjusted['packs'];
                $calculation['proposed']=$adjusted['proposed'];
            }
            $cap=$data['limit'] ?? null;
            $requested=$calculation['packs'];
            if($cap!==null) $requested=min($requested,(int) bcdiv($cap,$item->pack,0));
            $price=isset($data['price']) ? Dinero::cents($data['price']) : null;
            if(isset($data['budget']) && $price>0) $requested=min($requested,intdiv(Dinero::cents($data['budget']),$price));
            $snapshot=$calculation+['item'=>$item->name,'unit'=>$item->unit,'pack'=>$item->pack,'on'=>$today,'coverage'=>$data['end'],
                'arrival'=>$data['arrival'],'request_on'=>$arrival->subDays($supplier->lead_days)->toDateString(),'supplier'=>$supplier->name,
                'mode'=>$supplier->mode,'schedule'=>json_decode($supplier->schedule,true),'price'=>$price,'final_packs'=>$requested,
                'capital'=>$price===null ? null : $price*$requested,'first_shortage'=>$firstShortage,
                'early_shortage'=>$firstShortage!==null && $firstShortage<$data['arrival'],
                'free'=>$available,'incoming'=>$onTime,'days'=>$days,'projection'=>$projections,
                'uncovered'=>max(0,(float)bcsub($calculation['need'],bcmul((string)$requested,$item->pack,4),4)),
                'input'=>$data,'sample'=>$sample,'commitments'=>$commitments->all(),'pending_approval'=>$pendingApproval->all()];
            $json=json_encode($snapshot,JSON_THROW_ON_ERROR);
            $fingerprint=hash('sha256',$json);
            $existing=DB::table('stock_suggestions')->where('case_id',$case->id)->where('fingerprint',$fingerprint)->value('id');
            return $existing ?? DB::table('stock_suggestions')->insertGetId(['case_id'=>$case->id,'item_id'=>$item->id,
                'supplier_id'=>$supplier->id,'user_id'=>$actor,'fingerprint'=>$fingerprint,'snapshot'=>$json,
                'status'=>'proposed','created_at'=>now(),'updated_at'=>now()]);
        },3);
    }

    public function decide(CaseFile $case,int $actor,int $id,array $data): void
    {
        DB::transaction(function() use($case,$actor,$id,$data){
            CaseFile::query()->lockForUpdate()->findOrFail($case->id);
            $suggestion=DB::table('stock_suggestions')->where('case_id',$case->id)->lockForUpdate()->find($id);
            abort_unless($suggestion,404);
            if($suggestion->status!=='proposed') return;
            $order=null;
            if($data['status']==='accepted'){
                $snapshot=json_decode($suggestion->snapshot,true,512,JSON_THROW_ON_ERROR);
                $packs=$data['packs'] ?? $snapshot['final_packs'];
                if($packs<=0 || $snapshot['price']===null){
                    throw ValidationException::withMessages(['packs'=>'Confirma una cantidad positiva y un precio para preparar el pedido.']);
                }
                $order=$this->orders->order($case,$actor,['supplier'=>$suggestion->supplier_id,'expected_on'=>$snapshot['arrival'],
                    'note'=>'Sugerencia #'.$id.' · '.$data['reason'],
                    'lines'=>[['item'=>$suggestion->item_id,'quantity'=>(string)$packs,'price'=>Dinero::decimal($snapshot['price'])]]]);
            }
            DB::table('stock_suggestions')->where('id',$id)->update(['status'=>$data['status'],'order_id'=>$order,'reason'=>$data['reason'],'updated_at'=>now()]);
        },3);
    }

    private function fromPreparations(CaseFile $case,int $ingredient,array $data,int $days,string $date): array
    {
        if(!isset($data['prepared_item'],$data['forecast_portions'])) {
            throw ValidationException::withMessages(['forecast_portions'=>'Indica el plato y las porciones previstas durante la cobertura.']);
        }
        $product=$this->stock->item($case,$data['prepared_item']);
        $batches=DB::table('stock_preparations')->where('case_id',$case->id)->where('item_id',$product->id)
            ->whereIn('status',['ready','closed'])->where('portions','>',0)->where('created_at','>=',today()->subDays(35))
            ->latest('id')->limit(30)->get();
        $ratios=[];
        $inputs='0.0000';
        $output='0.0000';
        foreach($batches as $batch){
            $ingredients=collect(json_decode($batch->sources,true))->where('item',$ingredient);
            $quantity='0.0000';
            foreach($ingredients as $row) $quantity=bcadd($quantity,$row['quantity'],4);
            if(bccomp($quantity,'0',4)===0) continue;
            $inputs=bcadd($inputs,$quantity,4);
            $output=bcadd($output,$batch->portions,4);
            $ratios[$batch->id]=bcdiv($quantity,$batch->portions,6);
        }
        if(count($ratios)<2) {
            throw ValidationException::withMessages(['forecast_portions'=>'Se necesitan dos tandas comparables con consumo medido. Registra una estimación manual respaldada.']);
        }
        $ready=(string)$this->stock->usable($case,$product->id,$date)->where('ownership','own')
            ->where('expires_on','>=',$data['end'])->sum('quantity');
        $pending=bcsub((string)$data['forecast_portions'],$ready,4);
        if(bccomp($pending,'0',4)<0) $pending='0.0000';
        $ratio=bcdiv($inputs,$output,8);
        $daily=bcdiv(bcmul($pending,$ratio,8),(string)$days,4);
        return ['product'=>$product->name,'batches'=>array_keys($ratios),'coverage_days'=>35,'ready'=>$ready,
            'pending'=>$pending,'ratio'=>$ratio,'min'=>min($ratios),'max'=>max($ratios),'daily'=>$daily];
    }

    private static function sum(array $lots): string
    {
        $sum='0.0000';
        foreach($lots as $lot) $sum=bcadd($sum,$lot['remaining'],4);
        return $sum;
    }
}
