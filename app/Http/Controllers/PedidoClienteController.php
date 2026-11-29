<?php

namespace App\Http\Controllers;

use App\Models\CaseFile;
use App\Services\Operacion\PedidosClientes;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class PedidoClienteController extends Controller
{
    public function index(Request $request, CaseFile $case)
    {
        abort_unless($request->user()->can('posSell',$case) || $request->user()->can('kitchenWork',$case),403);
        $status = $request->validate(['status'=>['nullable',\Illuminate\Validation\Rule::in(array_keys(PedidosClientes::LABELS))]])['status'] ?? null;
        $orders = DB::table('customer_orders')->where('case_id',$case->id)->when($status,fn($q)=>$q->where('status',$status))
            ->orderByRaw("CASE WHEN status IN ('cancelled','delivered') THEN 1 ELSE 0 END")
            ->orderByRaw("CASE WHEN status NOT IN ('cancelled','delivered') THEN created_at END ASC")
            ->latest('id')->paginate(25)->withQueryString();
        $events = DB::table('order_events')->whereIn('order_id',$orders->pluck('id'))->orderBy('id')->get()->groupBy('order_id');
        $items = DB::table('stock_items')->where('case_id',$case->id)->where('active',true)->whereNotNull('price')
            ->where('tax_kind','<>','pending')->orderBy('name')->get();
        $shift = DB::table('pos_shifts')->where('case_id',$case->id)->where('user_id',$request->user()->id)
            ->where('status','open')->whereDate('business_on',today())->value('id');
        return view('mostrador.orders', compact('case','orders','events','items','shift'));
    }

    public function store(Request $request, CaseFile $case, PedidosClientes $service)
    {
        Gate::authorize('posSell',$case);
        if ($request->has('quantities')) {
            $quantities = $request->validate(['quantities'=>'required|array','quantities.*'=>'nullable|decimal:0,4|gt:0|max:100000'])['quantities'];
            $lines = [];
            foreach ($quantities as $item=>$quantity) {
                if ($quantity !== null) $lines[] = compact('item','quantity');
            }
            $request->merge(['lines'=>$lines]);
        }
        $data = $request->validate(['key'=>'required|uuid','customer'=>'nullable|string|max:150','lines'=>'required|array|min:1|max:50',
            'lines.*.item'=>'required|integer','lines.*.quantity'=>'required|decimal:0,4|gt:0|max:100000']);
        $service->create($case,$request->user()->id,$data);
        return back()->with('status','Pedido registrado.');
    }

    public function change(Request $request, CaseFile $case, int $order, PedidosClientes $service)
    {
        $target = $request->validate(['status'=>'required|in:confirmed,preparing,ready,delivered,cancelled'])['status'];
        Gate::authorize(in_array($target,['preparing','ready'],true) ? 'kitchenWork' : 'posSell',$case);
        $payment = $target === 'delivered' ? $request->validate(['shift'=>'required|integer','method'=>'required|in:cash,card,transfer']) : [];
        $service->transition($case,$request->user()->id,$order,$target,$payment);
        return back()->with('status','Estado del pedido actualizado.');
    }
}
