<?php

namespace App\Services\Operacion;

use App\Models\CaseFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CobrarVenta
{
    public function __construct(private Caja $cash,private Kardex $stock,private MayorOperativo $book,private FacturacionAcademica $academic) {}

    public function execute(CaseFile $case,int $actor,array $data,bool $canDiscount): object
    {
        $result=DB::transaction(function() use($case,$actor,$data,$canDiscount) {
            CaseFile::query()->lockForUpdate()->findOrFail($case->id);
            $fingerprint=HuellaSolicitud::calcular($data);
            $prior=DB::table('pos_sales')->where('case_id',$case->id)->where('request_key',$data['key'])->first();
            if ($prior) {
                abort_unless($prior->user_id===$actor,404);
                HuellaSolicitud::comprobar($prior->request_fingerprint,$fingerprint);
                return $prior;
            }
            $shift=$this->cash->ownOpen($case,$actor,$data['shift']);
            $date=today()->toDateString();
            if ($shift->business_on!==$date) $this->invalid('shift','Cuenta y cierra el turno del día anterior.');
            $this->book->period($case,$date);
            if (DB::table('pos_historical_summaries')->where('case_id',$case->id)->where('starts_on','<=',$date)->where('ends_on','>=',$date)->exists()) {
                $this->invalid('shift','El día está cubierto por un resumen histórico. Revisa sus ventas con Contabilidad.');
            }
            $reference='V-'.$data['key'];
            $total=$tax=$cost=0;
            $inventory='confirmed';
            $lines=[];
            foreach ($data['lines'] as $line) {
                $item=$this->stock->item($case,(int)$line['item']);
                if (!$item->active || $item->price===null || $item->tax_kind==='pending') {
                    $this->invalid('lines','Revisa precio, vigencia y tratamiento de '.$item->name.'.');
                }
                if (isset($line['version']) && (int)$line['version']!==$item->version) $this->invalid('lines','Cambió el catálogo. Actualiza los productos del cobro.');
                $quantity=(string)$line['quantity'];
                $gross=Dinero::quantityCents((int)$item->price,$quantity);
                $discount=Dinero::cents($line['discount'] ?? '0');
                if ($discount && !$canDiscount) $this->invalid('lines','Pide autorización de gerencia para aplicar el descuento.');
                if ($discount >= $gross) $this->invalid('lines','Verifica precio, cantidad y descuento de '.$item->name.'.');
                $charge=$gross-$discount;
                $lineTax=Dinero::tax($charge,(int)$item->tax_bps);
                $configured=$item->components ? json_decode($item->components,true,512,JSON_THROW_ON_ERROR) : [['item'=>$item->id,'quantity'=>'1']];
                $allocations=[];
                $lineCovered=true;
                foreach ($configured as $component) {
                    $part=$this->stock->item($case,(int)$component['item']);
                    if ($part->policy==='tracked') {
                        $selected=count($configured)===1 ? ($line['lot'] ?? null) : null;
                        $allocations=[...$allocations,...$this->stock->take($case,$actor,$part->id,
                            bcmul($quantity,$component['quantity'],4),$date,'sale',$reference,null,$selected)];
                    } elseif ($part->policy==='periodic') {
                        $inventory='periodic';
                        $lineCovered=false;
                    }
                }
                $lineCovered=$lineCovered && !collect($allocations)->contains('provisional',true);
                $lineCost=array_sum(array_column($allocations,'cost'));
                $total+=$charge;
                $tax+=$lineTax;
                $cost+=$lineCost;
                $lines[]=['item_id'=>$item->id,'quantity'=>$quantity,'price'=>$item->price,'discount'=>$discount,
                    'tax'=>$lineTax,'total'=>$charge,'cost'=>$lineCost,'snapshot'=>[
                        'name'=>$item->name,'sku'=>$item->sku,'unit'=>$item->unit,'version'=>$item->version,'policy'=>$item->policy,
                        'tax_kind'=>$item->tax_kind,'tax_bps'=>$item->tax_bps,'components'=>$configured,'allocations'=>$allocations,
                        'cost_state'=>$lineCovered ? 'covered' : 'partial',
                    ]];
            }
            $payments=[];
            $debits=[];
            $credit=null;
            foreach ($data['payments'] as $payment) {
                $amount=Dinero::cents($payment['applied']);
                if ($amount===0) continue;
                $method=$payment['method'];
                $received=$method==='cash' ? Dinero::cents($payment['received'] ?? $payment['applied']) : $amount;
                if ($received<$amount) $this->invalid('payments','El efectivo recibido es menor que el aplicado.');
                if ($method==='credit') {
                    if (empty($data['customer']) || empty($data['due_on']) || $data['due_on']<$date) {
                        $this->invalid('customer','El crédito requiere cliente y vencimiento vigente.');
                    }
                    $credit=['party'=>$data['customer'],'due_on'=>$data['due_on'],'amount'=>$amount];
                }
                $debits[MayorOperativo::TENDER_ACCOUNTS[$method]]=$amount;
                $payments[]=['method'=>$method,'applied'=>$amount,'received'=>$received,'change'=>$received-$amount];
            }
            if (array_sum($debits)!==$total) $this->invalid('payments','Distribuye el total exacto entre los medios de pago.');
            $sale=DB::table('pos_sales')->insertGetId(['case_id'=>$case->id,'shift_id'=>$shift->id,'user_id'=>$actor,
                'request_key'=>$data['key'],'request_fingerprint'=>$fingerprint,'reference'=>$reference,'business_on'=>$date,'subtotal'=>$total-$tax,'tax'=>$tax,
                'total'=>$total,'cost'=>$cost,'payment_state'=>$credit ? 'credit' : 'paid','inventory_state'=>$inventory,
                'takeaway'=>(bool)($data['takeaway'] ?? false),'created_at'=>now(),'updated_at'=>now(),
            ]);
            foreach ($lines as $line) {
                $line['snapshot']=json_encode($line['snapshot'],JSON_THROW_ON_ERROR);
                DB::table('pos_sale_lines')->insert($line+['sale_id'=>$sale]);
            }
            $debits['5101']=$cost;
            $entry=$this->book->post($case,$actor,$date,$reference,'Venta de mostrador','sale',
                $debits,['4101'=>$total-$tax,'2103'=>$tax,'1104'=>$cost],'sale',$credit);
            DB::table('pos_sales')->where('id',$sale)->update(['entry_id'=>$entry->id]);
            foreach ($payments as $payment) DB::table('pos_tenders')->insert($payment+[
                'shift_id'=>$shift->id,'sale_id'=>$sale,'user_id'=>$actor,'entry_id'=>$entry->id,'created_at'=>now(),
            ]);
            $kind=$data['document'] ?? 'invoice';
            $receiver=$kind==='credit_fiscal' ? ($data['receiver'] ?? []) : [];
            if ($kind==='credit_fiscal' && (empty($receiver['name']) || empty($receiver['registration']) || empty($receiver['activity']) || empty($receiver['address'])
                || !str_starts_with($receiver['registration'],'FICT-'))) {
                $this->invalid('receiver','Completa los datos del receptor ficticio. Usa un registro con prefijo FICT-.');
            }
            $doc=$this->academic->create($case,$sale,$kind,['reference'=>$reference,'on'=>$date,'currency'=>'USD','receiver'=>$receiver,
                'lines'=>array_map(fn($line)=>array_diff_key($line,['cost'=>true,'item_id'=>true,'snapshot'=>true])+[
                    'name'=>$line['snapshot']['name'],'unit'=>$line['snapshot']['unit'],'tax_kind'=>$line['snapshot']['tax_kind'],
                ],$lines),'totals'=>['subtotal'=>$total-$tax,'tax'=>$tax,'total'=>$total]]);
            DB::afterCommit(fn()=> rescue(fn()=> $this->academic->process($doc,$actor)));
            return DB::table('pos_sales')->find($sale);
        },3);
        return $result;
    }

    private function invalid(string $field,string $message): never
    {
        throw ValidationException::withMessages([$field=>$message]);
    }
}
