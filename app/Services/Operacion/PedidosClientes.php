<?php

namespace App\Services\Operacion;

use App\Models\CaseFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class PedidosClientes
{
    public const LABELS = ['pending'=>'Pendiente','confirmed'=>'Confirmado','preparing'=>'En preparación',
        'ready'=>'Listo','delivered'=>'Entregado','cancelled'=>'Cancelado'];
    public const NEXT = ['pending'=>['confirmed','cancelled'],'confirmed'=>['preparing','cancelled'],
        'preparing'=>['ready','cancelled'],'ready'=>['delivered','cancelled']];

    public function __construct(private DisponibilidadMostrador $availability, private Kardex $stock, private CobrarVenta $sales) {}

    public function create(CaseFile $case, int $actor, array $data): int
    {
        return DB::transaction(function () use ($case,$actor,$data) {
            CaseFile::query()->lockForUpdate()->findOrFail($case->id);
            $query = DB::table('customer_orders')->where('case_id',$case->id);
            $fingerprint = HuellaSolicitud::calcular($data);
            if ($prior = $query->where('request_key',$data['key'])->first()) {
                abort_unless($prior->user_id === $actor,404);
                HuellaSolicitud::comprobar($prior->fingerprint,$fingerprint);
                return $prior->id;
            }
            $catalog = $this->availability->catalog($case);
            $lines = [];
            foreach ($data['lines'] as $line) {
                $item = $catalog->get($line['item']);
                if (!$item || !$item->active || !$item->price || Dinero::quantityCents($item->price,(string)$line['quantity']) <= 0 || $item->tax_kind === 'pending'
                    || !$this->availability->requirements($item,$catalog)['valid']) {
                    throw ValidationException::withMessages(['lines'=>'Revisa los productos del pedido.']);
                }
                $lines[] = ['item'=>$item->id,'quantity'=>(string)$line['quantity'],'version'=>$item->version,
                    'name'=>$item->name,'price'=>$item->price];
            }
            $id = DB::table('customer_orders')->insertGetId(['case_id'=>$case->id,'user_id'=>$actor,
                'request_key'=>$data['key'],'sale_key'=>(string)Str::uuid(),'fingerprint'=>$fingerprint,
                'customer'=>$data['customer'] ?? null,'lines'=>json_encode($lines,JSON_THROW_ON_ERROR),
                'created_at'=>now(),'updated_at'=>now()]);
            $this->event($id,$actor,'pending');
            return $id;
        },3);
    }

    private function event(int $order, ?int $actor, string $status): void
    {
        DB::table('order_events')->insert(['order_id'=>$order,'user_id'=>$actor,'status'=>$status,'created_at'=>now()]);
    }

    public function transition(CaseFile $case, int $actor, int $id, string $target, array $payment = []): void
    {
        DB::transaction(function () use ($case,$actor,$id,$target,$payment) {
            CaseFile::query()->lockForUpdate()->findOrFail($case->id);
            $query = DB::table('customer_orders')->where('case_id',$case->id)->where('id',$id);
            $order = (clone $query)->lockForUpdate()->first();
            abort_unless($order,404);
            if ($order->status === $target) {
                if ($target === 'delivered') {
                    $same = DB::table('pos_tenders')->where('sale_id',$order->sale_id)->whereNull('return_id')
                        ->where('shift_id',$payment['shift'])->where('user_id',$actor)->where('method',$payment['method'])->exists();
                    if (!$same) throw ValidationException::withMessages(['method'=>'La entrega ya fue cobrada con otras condiciones.']);
                }
                return;
            }
            if (!in_array($target,self::NEXT[$order->status] ?? [],true)
                || ($target !== 'cancelled' && $order->expires_at && now()->gte($order->expires_at))) {
                throw ValidationException::withMessages(['status'=>'El pedido venció o la transición no corresponde a su estado.']);
            }
            $lines = json_decode($order->lines,true,512,JSON_THROW_ON_ERROR);
            $update = ['status'=>$target,'updated_at'=>now()];
            if ($target === 'confirmed') {
                $update['expires_at'] = now()->addHours(2);
                $query->update($update);
                $this->reserve($case,$id,$lines);
            }
            if ($target === 'delivered') {
                $holds = DB::table('order_reservations as r')->join('stock_lots as l','l.id','=','r.lot_id')
                    ->where('order_id',$id)->get(['r.*','l.item_id']);
                $assigned = [];
                foreach ($holds as $hold) $assigned[$hold->line_index][$hold->item_id][] = $hold;
                // Release only this order's holds inside the same transaction as stock withdrawal.
                $query->update(['expires_at'=>now()]);
                $update['expires_at'] = $order->expires_at;
                $amount = array_sum(array_map(fn ($l)=>Dinero::quantityCents($l['price'],$l['quantity']),$lines));
                $sale = $this->sales->execute($case,$actor,['key'=>$order->sale_key,'shift'=>$payment['shift'],
                    'lines'=>$lines,'customer'=>$order->customer,'payments'=>[['method'=>$payment['method'],
                    'applied'=>Dinero::decimal($amount)]]],false,$assigned);
                $update['sale_id'] = $sale->id;
            }
            $query->update($update);
            $this->event($id,$actor,$target);
        },3);
    }

    private function reserve(CaseFile $case, int $id, array $lines): void
    {
        $catalog = $this->availability->catalog($case);
        foreach ($lines as $index=>$line) {
            $item = $catalog->get($line['item']);
            $recipe = $this->availability->requirements($item,$catalog);
            if (!$item->active || !$recipe['valid'] || $item->version !== $line['version']) {
                throw ValidationException::withMessages(['lines'=>'Cambió la composición del pedido.']);
            }
            foreach ($recipe['tracked'] as $part=>$factor) {
                $needed = $this->availability->consumption($line['quantity'],$factor);
                foreach ($this->stock->fefo($case,$part,today()->toDateString())->get() as $lot) {
                    $out = bccomp($needed,$lot->free_quantity,4) <= 0 ? $needed : $lot->free_quantity;
                    DB::table('order_reservations')->insert(['order_id'=>$id,'line_index'=>$index,'lot_id'=>$lot->id,'quantity'=>$out]);
                    $needed = bcsub($needed,$out,4);
                    if (bccomp($needed,'0',4) === 0) break;
                }
                if (bccomp($needed,'0',4)>0) throw ValidationException::withMessages(['stock'=>'Existencia insuficiente para reservar.']);
            }
        }
    }

    public function expire(): void
    {
        $due = DB::table('customer_orders')->whereIn('status',['confirmed','preparing','ready'])->where('expires_at','<=',now());
        foreach ((clone $due)->get(['id','case_id']) as $order) {
            DB::transaction(function () use ($due,$order) {
                CaseFile::query()->lockForUpdate()->findOrFail($order->case_id);
                if ((clone $due)->where('id',$order->id)->update(['status'=>'cancelled','updated_at'=>now()])) {
                    $this->event($order->id,null,'cancelled');
                }
            },3);
        }
    }
}
