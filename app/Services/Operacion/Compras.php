<?php

namespace App\Services\Operacion;

use App\Models\CaseFile;
use App\Models\DailyOperation;
use App\Models\User;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class Compras
{
    public function __construct(private Kardex $stock,private MayorOperativo $book) {}

    public function order(CaseFile $case,int $actor,array $data): int
    {
        return DB::transaction(function() use($case,$actor,$data){
            CaseFile::query()->lockForUpdate()->findOrFail($case->id);
            $this->supplier($case,$data['supplier']);
            $id=DB::table('stock_orders')->insertGetId([
                'case_id'=>$case->id,'supplier_id'=>$data['supplier'],'user_id'=>$actor,
                'expected_on'=>$data['expected_on'],'status'=>'draft','note'=>$data['note'] ?? null,'created_at'=>now(),'updated_at'=>now(),
            ]);
            foreach($data['lines'] as $line){
                $item=$this->stock->item($case,$line['item']);
                abort_unless($item->active && $item->policy!=='none',409,'El artículo no admite una compra.');
                DB::table('stock_order_lines')->insert([
                    'order_id'=>$id,'item_id'=>$item->id,'quantity'=>$line['quantity'],'factor'=>$item->pack,
                    'unit'=>$item->purchase_unit ?? $item->unit,'pack_price'=>Dinero::cents($line['price']),
                ]);
            }
            return $id;
        },3);
    }

    public function approve(CaseFile $case,int $actor,int $id): void
    {
        DB::transaction(function() use($case,$actor,$id){
            CaseFile::query()->lockForUpdate()->findOrFail($case->id);
            $order=$this->find($case,$id);
            if ($order->status!=='draft' && $order->approved_by!==null && (int)$order->approved_by===$actor
                && in_array($order->status,['approved','partial','received'],true)) {
                return;
            }
            abort_unless($order->status==='draft',409,'El pedido ya se resolvió.');
            DB::table('stock_orders')->where('id',$id)->update(['status'=>'approved','approved_by'=>$actor,'updated_at'=>now()]);
        },3);
    }

    public function receive(CaseFile $case,int $actor,int $id,array $data): int
    {
        return DB::transaction(function() use($case,$actor,$id,$data){
            CaseFile::query()->lockForUpdate()->findOrFail($case->id);
            $fingerprint=HuellaSolicitud::calcular($data);
            $prior=DB::table('stock_receipts')->where('case_id',$case->id)->where('request_key',$data['key'])->first();
            if ($prior) {
                abort_unless($prior->order_id===$id && $prior->user_id===$actor,404);
                HuellaSolicitud::comprobar($prior->request_fingerprint,$fingerprint);
                return $prior->id;
            }
            $order=$this->find($case,$id);
            abort_unless(in_array($order->status,['approved','partial'],true),409,'El pedido no tiene cantidades pendientes de recepción.');
            $date=$data['on'];
            $location=$data['location'];
            $this->stock->location($case,$location);
            $reference='REC-'.$data['key'];
            $receipt=DB::table('stock_receipts')->insertGetId([
                'case_id'=>$case->id,'order_id'=>$id,'user_id'=>$actor,'request_key'=>$data['key'],'request_fingerprint'=>$fingerprint,'received_on'=>$date,
                'detail'=>'[]','created_at'=>now(),'updated_at'=>now(),
            ]);
            $total=0;
            $details=[];
            $rejectedByItem = [];
            foreach($data['lines'] as $line){
                $ordered=DB::table('stock_order_lines')->where('order_id',$id)->where('item_id',$line['item'])->lockForUpdate()->first();
                abort_unless($ordered,404);
                $accepted=(string)$line['accepted'];
                $rejected=(string)($line['rejected'] ?? '0');
                if (bccomp($accepted,'0',4)===0 && bccomp($rejected,'0',4)===0) continue;
                $previousRejected = $rejectedByItem[$ordered->item_id] ?? '0';
                $remaining = bcsub(bcsub($ordered->quantity, $ordered->accepted, 4), $previousRejected, 4);
                if (bccomp(bcadd($accepted,$rejected,4),$remaining,4)>0) {
                    throw ValidationException::withMessages(['lines'=>'La entrega supera lo pendiente en el pedido.']);
                }
                if (bccomp($rejected,'0',4)>0 && empty($line['reason'])) {
                    throw ValidationException::withMessages(['lines'=>'Describe por qué se rechazó parte de la entrega.']);
                }
                $base=bcmul($accepted,$ordered->factor,4);
                $price=isset($line['actual_price']) ? Dinero::cents($line['actual_price']) : (int)$ordered->pack_price;
                $own=($line['ownership'] ?? 'own')==='own';
                $value=$own ? Dinero::quantityCents($price,$accepted) : 0;
                $lot=null;
                if (bccomp($accepted,'0',4)>0) {
                    $lot=$this->stock->receive($case,$actor,$ordered->item_id,$location,$base,$value,$date,'receipt',$reference,[
                        'supplier_id'=>$order->supplier_id,'receipt_id'=>$receipt,'external_lot'=>$line['external_lot'] ?? null,
                        'expires_on'=>$line['expires_on'] ?? null,'ownership'=>$own ? 'own' : 'consignment',
                    ]);
                    DB::table('stock_order_lines')->where('id',$ordered->id)->update(['accepted'=>bcadd($ordered->accepted,$accepted,4)]);
                }
                $total+=$value;
                $rejectedByItem[$ordered->item_id] = bcadd($previousRejected, $rejected, 4);
                $details[]=['item'=>$line['item'],'accepted'=>$accepted,'rejected'=>$rejected,'unit'=>$ordered->unit,
                    'factor'=>$ordered->factor,'base'=>$base,'lot'=>$lot,'agreed_price'=>$ordered->pack_price,'actual_price'=>$price,
                    'reason'=>$line['reason'] ?? null,'value'=>$value,'ownership'=>$own ? 'own' : 'consignment'];
            }
            if (!$details) throw ValidationException::withMessages(['lines'=>'Registra al menos una cantidad recibida o rechazada.']);
            $entry=$total ? $this->book->post($case,$actor,$date,$reference,'Recepción de compra','purchase',
                ['1104'=>$total],['2105'=>$total],'receipt') : null;
            DB::table('stock_receipts')->where('id',$receipt)->update([
                'detail'=>json_encode($details,JSON_THROW_ON_ERROR),'entry_id'=>$entry?->id,'updated_at'=>now(),
            ]);
            $pending=DB::table('stock_order_lines')->where('order_id',$id)->whereColumn('accepted','<','quantity')->exists();
            DB::table('stock_orders')->where('id',$id)->update(['status'=>$pending ? 'partial' : 'received','updated_at'=>now()]);
            return $receipt;
        },3);
    }

    public function invoice(CaseFile $case,int $actor,int $receiptId,array $data): void
    {
        DB::transaction(function() use($case,$actor,$receiptId,$data){
            CaseFile::query()->lockForUpdate()->findOrFail($case->id);
            $receipt=DB::table('stock_receipts')->where('case_id',$case->id)->find($receiptId);
            abort_unless($receipt,404);
            $order=$this->find($case,$receipt->order_id);
            $supplier=$this->supplier($case,$order->supplier_id,false);
            $fingerprint=HuellaSolicitud::calcular([
                'folio'=>$data['folio'],'total'=>Dinero::cents($data['total']),'on'=>$data['on'],
                'due_on'=>$data['due_on'],'evidence'=>isset($data['evidence']) ? (int)$data['evidence'] : null,
            ]);
            $existing=DB::table('stock_invoices')->where('case_id',$case->id)->where('receipt_id',$receiptId)->first();
            if ($existing) {
                $sameFields=$existing->folio===$data['folio'] && (int)$existing->total===Dinero::cents($data['total'])
                    && (string)$existing->due_on===(string)$data['due_on']
                    && ($existing->evidence_id===null ? null : (int)$existing->evidence_id)===(isset($data['evidence']) ? (int)$data['evidence'] : null);
                if ($existing->request_fingerprint!==null) {
                    HuellaSolicitud::comprobar($existing->request_fingerprint,$fingerprint,'folio');
                } elseif (!$sameFields || (string) $data['on'] !== DB::table('entries')
                    ->where('case_id', $case->id)->where('id', $existing->entry_id)->value('posted_on')) {
                    throw ValidationException::withMessages(['folio'=>'Esta recepción ya tiene una factura con otros datos. Consulta el registro anterior.']);
                }
                return;
            }
            if (DB::table('stock_invoices')->where('case_id',$case->id)->where(
                fn($q)=>$q->where('receipt_id',$receiptId)->orWhere(fn($other)=>$other->where('supplier_id',$supplier->id)->where('folio',$data['folio']))
            )->exists()) {
                throw ValidationException::withMessages(['folio'=>'Ya existe una factura con esta recepción o folio de proveedor.']);
            }
            $total=array_sum(array_column(json_decode($receipt->detail,true,512,JSON_THROW_ON_ERROR),'value'))
                -(int)DB::table('stock_moves')->join('stock_lots','stock_moves.lot_id','=','stock_lots.id')
                    ->where('stock_lots.receipt_id',$receiptId)->where('stock_moves.kind','supplier_return')->sum(DB::raw('-stock_moves.value'));
            if ($total<=0 || $total!==Dinero::cents($data['total'])) {
                throw ValidationException::withMessages(['total'=>'El importe debe corresponder al valor pendiente de la recepción.']);
            }
            $evidence=isset($data['evidence']) ? $case->evidence()->visibleTo(User::findOrFail($actor), $case)->findOrFail($data['evidence'])->id : null;
            if ($case->scope==='real' && !$evidence) {
                throw ValidationException::withMessages(['evidence'=>'Vincula la factura externa guardada en Documentos.']);
            }
            $entry=$this->book->post($case,$actor,$data['on'],'FAC-REC-'.$receiptId,'Factura de '.$supplier->name,'purchase',
                ['2105'=>$total],['2101'=>$total],'invoice',['party'=>$supplier->name,'due_on'=>$data['due_on'],'amount'=>$total],$evidence);
            DB::table('stock_invoices')->insert(['case_id'=>$case->id,'supplier_id'=>$supplier->id,'receipt_id'=>$receiptId,
                'entry_id'=>$entry->id,'folio'=>$data['folio'],'evidence_id'=>$evidence,'total'=>$total,'due_on'=>$data['due_on'],
                'request_fingerprint'=>$fingerprint,'created_at'=>now()]);
        },3);
    }

    public function returnToSupplier(CaseFile $case,int $actor,int $lotId,array $data): void
    {
        DB::transaction(function() use($case,$actor,$lotId,$data){
            CaseFile::query()->lockForUpdate()->findOrFail($case->id);
            $lot=$this->stock->lot($case,$lotId);
            abort_unless($lot->receipt_id,409,'Selecciona una partida recibida de un proveedor.');
            $reference='DEV-P-'.$data['key'];
            $fingerprint=HuellaSolicitud::calcular($data);
            $prior=DB::table('stock_moves')->where('case_id',$case->id)->where('reference',$reference)->where('kind','supplier_return')->first();
            if ($prior) {
                if ((int)$prior->lot_id!==$lotId) {
                    throw ValidationException::withMessages(['key'=>'La clave ya corresponde a otra devolución a proveedor.']);
                }
                if ($prior->request_fingerprint!==null) {
                    HuellaSolicitud::comprobar($prior->request_fingerprint,$fingerprint);
                } elseif (bccomp(ltrim((string)$prior->quantity,'-'),(string)$data['quantity'],4)!==0) {
                    throw ValidationException::withMessages(['key'=>'Esta devolución ya se registró con otra cantidad.']);
                }
                return;
            }
            if (DB::table('stock_moves')->where('case_id',$case->id)->where('reference',$reference)->exists()) {
                throw ValidationException::withMessages(['key'=>'La clave ya corresponde a otro movimiento de inventario.']);
            }
            $invoice=DB::table('stock_invoices')->where('receipt_id',$lot->receipt_id)->first();
            abort_if($data['on']<$lot->received_on,422,'La devolución debe ser posterior a la recepción.');
            $evidence=isset($data['evidence']) ? $case->evidence()->visibleTo(User::findOrFail($actor), $case)->findOrFail($data['evidence'])->id : null;
            if ($invoice && $case->scope==='real' && !$evidence) {
                throw ValidationException::withMessages(['evidence'=>'Vincula el respaldo externo de la devolución facturada.']);
            }
            $cost=$this->stock->remove($case,$actor,$lot,$data['quantity'],$data['on'],'supplier_return',$reference,$data['reason']);
            DB::table('stock_moves')->where('case_id',$case->id)->where('reference',$reference)
                ->where('lot_id',$lotId)->where('kind','supplier_return')->update(['request_fingerprint'=>$fingerprint]);
            if (!$cost) return;
            if (!$invoice) {
                $this->book->post($case,$actor,$data['on'],$reference,'Devolución a proveedor','other',
                    ['2105'=>$cost],['1104'=>$cost],'supplier_return',null,$evidence);
                return;
            }
            $invoiceMovement=$case->entries()->findOrFail($invoice->entry_id)->movement_id;
            $original=DailyOperation::where('case_id',$case->id)->where('movement_id',$invoiceMovement)->firstOrFail();
            if ($data['on']<$original->movement->occurred_on->toDateString() || $cost>Dinero::cents($original->balance())) {
                throw ValidationException::withMessages(['quantity'=>'Revisa la fecha y el saldo de la factura. El excedente sobre el saldo requiere recuperar dinero del proveedor.']);
            }
            $entry=$this->book->post($case,$actor,$data['on'],$reference,'Crédito por devolución a proveedor','other',
                ['2101'=>$cost],['1104'=>$cost],'supplier_return',null,$evidence);
            DailyOperation::create(['case_id'=>$case->id,'movement_id'=>$entry->movement_id,'original_id'=>$original->id,
                'submission_key'=>(string)Str::uuid(),'kind'=>'pay','payment_mode'=>'credit','party'=>$original->party,
                'amount'=>Dinero::decimal($cost)]);
        },3);
    }

    public function settleConsignment(CaseFile $case, int $actor, int $supplierId, array $data): int
    {
        return DB::transaction(function () use ($case,$actor,$supplierId,$data) {
            CaseFile::query()->lockForUpdate()->findOrFail($case->id);
            $supplier = DB::table('stock_suppliers')->where('case_id',$case->id)->find($supplierId);
            abort_unless($supplier,404);
            $prior = DB::table('consignment_settlements')->where('case_id',$case->id)->where('request_key',$data['key'])->first();
            if ($prior) {
                abort_unless($prior->user_id === $actor && $prior->supplier_id === $supplierId && $prior->due_on === $data['due_on'],409);
                return $prior->id;
            }
            $rows = DB::table('consignment_activity as a')->join('stock_lots as l','l.id','=','a.lot_id')
                ->where('l.case_id',$case->id)->where('l.supplier_id',$supplierId)->whereNull('a.settlement_id')->get(['a.id','a.due']);
            $amount = (int)$rows->sum('due');
            if ($amount <= 0) throw ValidationException::withMessages(['amount'=>'No hay un saldo positivo. Los créditos quedan para la siguiente liquidación.']);
            $id = DB::table('consignment_settlements')->insertGetId(['case_id'=>$case->id,'supplier_id'=>$supplierId,
                'user_id'=>$actor,'request_key'=>$data['key'],'due_on'=>$data['due_on'],'amount'=>$amount]);
            $entry = $this->book->post($case,$actor,today()->toDateString(),'LIQ-'.$id,'Liquidación de consignación','purchase',
                ['2105'=>$amount],['2101'=>$amount],'consignment',['party'=>$supplier->name,'due_on'=>$data['due_on'],'amount'=>$amount]);
            DB::table('consignment_settlements')->where('id',$id)->update(['entry_id'=>$entry->id]);
            DB::table('consignment_activity')->whereIn('id',$rows->pluck('id'))->update(['settlement_id'=>$id]);
            return $id;
        },3);
    }

    public function find(CaseFile $case,int $id): object
    {
        $order=DB::table('stock_orders')->where('case_id',$case->id)->lockForUpdate()->find($id);
        abort_unless($order,404);
        return $order;
    }

    private function supplier(CaseFile $case,int $id,bool $mustBeActive=true): object
    {
        $supplier=DB::table('stock_suppliers')->where('case_id',$case->id)->when($mustBeActive,fn($q)=>$q->where('active',true))->find($id);
        abort_unless($supplier,404);
        return $supplier;
    }
}
