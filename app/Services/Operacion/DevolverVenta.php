<?php

namespace App\Services\Operacion;

use App\Models\CaseFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class DevolverVenta
{
    public function __construct(private Caja $cash,private Kardex $stock,private MayorOperativo $book) {}

    public function execute(CaseFile $case,int $actor,int $saleId,array $data,?int $shiftUser=null): void
    {
        DB::transaction(function() use($case,$actor,$saleId,$data,$shiftUser){
            CaseFile::query()->lockForUpdate()->findOrFail($case->id);
            $sale=DB::table('pos_sales')->where('case_id',$case->id)->find($saleId);
            abort_unless($sale,404);
            $fingerprint=HuellaSolicitud::calcular($data);
            $prior=DB::table('pos_returns')->where('case_id',$case->id)->where('request_key',$data['key'])->first();
            if($prior){
                abort_unless($prior->sale_id===$saleId && $prior->user_id===$actor,409);
                HuellaSolicitud::comprobar($prior->request_fingerprint,$fingerprint);
                return;
            }
            $shift=$this->cash->ownOpen($case,$shiftUser ?? $actor,$data['shift']);
            $date=today()->toDateString();
            abort_unless($shift->business_on===$date,409,'Abre un turno de hoy para registrar el reembolso.');
            $line=DB::table('pos_sale_lines')->where('sale_id',$saleId)->find($data['line']);
            abort_unless($line,404);
            $previous=DB::table('pos_returns')->where('sale_line_id',$line->id);
            $before=(string)$previous->sum('quantity');
            $after=bcadd($before,$data['quantity'],4);
            if(bccomp($after,$line->quantity,4)>0) {
                throw ValidationException::withMessages(['quantity'=>'La cantidad supera lo vendido y aún sin devolución.']);
            }
            $total=Dinero::fraction($line->total,$after,$line->quantity)-Dinero::fraction($line->total,$before,$line->quantity);
            $tax=Dinero::fraction($line->tax,$after,$line->quantity)-Dinero::fraction($line->tax,$before,$line->quantity);
            $method=$data['method'];
            $available=(int)DB::table('pos_tenders')->where('sale_id',$saleId)->where('method',$method)->sum('applied');
            if($total<=0 || $total>$available || ($method==='cash' && $this->cash->totals($shift)['cash']<$total)){
                throw ValidationException::withMessages(['method'=>'El importe supera lo disponible para devolver por ese medio.']);
            }
            $id=DB::table('pos_returns')->insertGetId(['case_id'=>$case->id,'sale_id'=>$saleId,'sale_line_id'=>$line->id,'shift_id'=>$shift->id,
                'user_id'=>$actor,'request_key'=>$data['key'],'request_fingerprint'=>$fingerprint,'quantity'=>$data['quantity'],'amount'=>$total,'tax'=>$tax,
                'disposition'=>$data['disposition'],'reason'=>$data['reason'],'created_at'=>now(),'updated_at'=>now()]);
            $reference='DEV-'.$data['key'];
            $returnedCost=0;
            $agreement = DB::table('consignment_activity')->where('sale_line_id',$line->id)->whereNull('return_id')->first();
            $due = 0;
            if ($agreement) {
                $refundedNet = $total-$tax;
                $previousDue = -(int)DB::table('consignment_activity')->where('sale_line_id',$line->id)->whereNotNull('return_id')->sum('due');
                $previousCommission = -(int)DB::table('consignment_activity')->where('sale_line_id',$line->id)->whereNotNull('return_id')->sum('commission');
                $due = Dinero::supplierRefund($refundedNet,$agreement->due,$agreement->commission,
                    $previousDue,$previousCommission,$after,$line->quantity);
                DB::table('consignment_activity')->insert(['lot_id'=>$agreement->lot_id,'sale_line_id'=>$line->id,
                    'return_id'=>$id,'quantity'=>bcsub('0',$data['quantity'],4),'commission'=>-($refundedNet-$due),'due'=>-$due]);
            }
            if($data['disposition']==='stock'){
                $snapshot=json_decode($line->snapshot,true,512,JSON_THROW_ON_ERROR);
                if(count($snapshot['components'])!==1 || count($snapshot['allocations'])!==1) {
                    throw ValidationException::withMessages(['disposition'=>'Revisa la partida y los componentes antes de reingresar un producto mixto.']);
                }
                $allocation=$snapshot['allocations'][0];
                $lot=$this->stock->lot($case,$allocation['lot']);
                if (!$this->stock->fitOn($lot, $date)) {
                    throw ValidationException::withMessages(['disposition'=>'La partida original no es apta. Registra solo el reintegro o la merma.']);
                }
                $allocated = (string) $allocation['quantity'];
                $afterQuantity = bcdiv(bcmul($allocated, $after, 8), $line->quantity, 4);
                $beforeQuantity = bcdiv(bcmul($allocated, $before, 8), $line->quantity, 4);
                $quantity = bcsub($afterQuantity, $beforeQuantity, 4);
                if (bccomp($quantity, '0', 4) === 0) {
                    throw ValidationException::withMessages([
                        'quantity' => 'La cantidad es demasiado pequeña para reingresarla a inventario.',
                    ]);
                }
                $returnedCost=Dinero::fraction($allocation['cost'],$after,$line->quantity)-Dinero::fraction($allocation['cost'],$before,$line->quantity);
                $this->stock->receive($case,$actor,$lot->item_id,$lot->location_id,$quantity,$returnedCost,$date,'sale_return',$reference,[
                    'origin_id'=>$lot->id,'preparation_id'=>$lot->preparation_id,'supplier_id'=>$lot->supplier_id,
                    'receipt_id'=>$lot->receipt_id,'external_lot'=>$lot->external_lot,'expires_on'=>$lot->expires_on,
                    'ownership'=>$lot->ownership,'commission_bps'=>$lot->commission_bps,
                ]);
            }
            $waste=$data['disposition']==='waste' ? Dinero::fraction($line->cost,$after,$line->quantity)-Dinero::fraction($line->cost,$before,$line->quantity) : 0;
            $entry=$this->book->post($case,$actor,$date,$reference,'Devolución de '.$sale->reference,'other',
                ['4101'=>$total-$tax-$due,'2105'=>$due,'2103'=>$tax,'1104'=>$returnedCost,'5106'=>$waste],
                [MayorOperativo::TENDER_ACCOUNTS[$method]=>$total,'5101'=>$returnedCost+$waste],'sale_return');
            DB::table('pos_returns')->where('id',$id)->update(['entry_id'=>$entry->id]);
            DB::table('pos_tenders')->insert(['shift_id'=>$shift->id,'sale_id'=>$saleId,'return_id'=>$id,'method'=>$method,
                'applied'=>-$total,'entry_id'=>$entry->id,'user_id'=>$actor,'reason'=>$data['reason'],'created_at'=>now()]);
        },3);
    }
}
