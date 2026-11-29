@extends('layouts.app')
@section('title','Pedidos de clientes')
@section('content')
<header class="page-head"><div><h1>Pedidos de clientes</h1></div></header>
@can('posSell',$case)
<details class="panel order-create" @if($errors->has("lines") || old("quantities")) open @endif><summary>Registrar pedido</summary>
<form method="post" action="{{ route('orders.store',$case) }}" class="form-stack">@csrf
<input type="hidden" name="key" value="{{ \Illuminate\Support\Str::uuid() }}">
<label>Cliente (opcional)<input name="customer" maxlength="150"></label>
@foreach($items as $product)
<label>{{ $product->name }} · {{ \App\Services\Operacion\Dinero::decimal($product->price) }} USD
<input name="quantities[{{ $product->id }}]" type="number" min="0.0001" max="100000" step="0.0001" placeholder="Cantidad"></label>
@endforeach
<button class="btn">Guardar pedido</button></form></details>
@endcan
<form class="form-row panel" method="get"><label>Estado<select name="status"><option value="">Todos los estados</option>@foreach(\App\Services\Operacion\PedidosClientes::LABELS as $value=>$label)<option value="{{ $value }}" @selected(request('status')===$value)>{{ $label }}</option>@endforeach</select></label><button class="btn btn-secondary">Filtrar pedidos</button></form>
<p class="muted">Los pedidos activos aparecen primero, por orden de llegada.</p><div class="order-board">@forelse($orders as $order)
<section class="panel order-card"><header class="group-title"><h2>Pedido #{{ $order->id }}</h2><x-status :value="$order->status" /></header>
@if(!in_array($order->status,['delivered','cancelled']))<p class="order-wait">En este estado desde {{ \Illuminate\Support\Carbon::parse($order->updated_at)->format('H:i') }} · {{ (int)\Illuminate\Support\Carbon::parse($order->updated_at)->diffInMinutes(now()) }} min</p>@endif
<p>{{ $order->customer ?? 'Cliente de mostrador' }}</p>
@foreach(json_decode($order->lines) as $line)<p>{{ $line->quantity }} × {{ $line->name }}</p>@endforeach
<details><summary>Historial del pedido</summary>@foreach($events->get($order->id,collect()) as $event)
<p>{{ \App\Services\Operacion\PedidosClientes::LABELS[$event->status] }} · {{ $event->created_at }}</p>
@endforeach
</details>
@php($times = $events->get($order->id,collect())->keyBy('status'))
@if($times->has('preparing') && $times->has('ready'))
<p>Preparación: {{ (int) \Illuminate\Support\Carbon::parse($times['preparing']->created_at)->diffInMinutes($times['ready']->created_at) }} min</p>
@endif
@if($order->expires_at)<p>Reserva válida hasta {{ $order->expires_at }}</p>@endif
@if($order->sale_id)@can('posSell',$case)<a href="{{ route('pos.ticket',[$case,$order->sale_id]) }}">Ver comprobante</a>@endcan @endif
@foreach(\App\Services\Operacion\PedidosClientes::NEXT[$order->status] ?? [] as $target)
@can(in_array($target,['preparing','ready'])?'kitchenWork':'posSell',$case)
<form method="post" @if($target==='cancelled') data-confirm="¿Cancelar este pedido y liberar sus reservas?" @endif action="{{ route('orders.change',[$case,$order->id]) }}" class="form-stack">@csrf
<input type="hidden" name="status" value="{{ $target }}">
@if($target==='delivered')
<input type="hidden" name="shift" value="{{ $shift }}">
@unless($shift)<p class="notice notice-info">Abre un turno en Mostrador para cobrar y entregar.</p>@endunless
<label>Pago exacto<select name="method"><option value="cash">Efectivo</option><option value="card">Tarjeta</option><option value="transfer">Transferencia</option></select></label>
@endif
<button class="btn btn-secondary" @disabled($target==='delivered' && !$shift)>{{ $target==='delivered'?'Cobrar y entregar':(['confirmed'=>'Confirmar pedido','preparing'=>'Empezar preparación','ready'=>'Marcar listo','cancelled'=>'Cancelar pedido'][$target]) }}</button>
</form>@endcan
@endforeach
</section>
@empty<p class="empty">No hay pedidos para esta selección.</p>@endforelse</div>
@include('layouts.pagination',['items'=>$orders])
@endsection
