@extends('layouts.app')
@section('title','Consignaciones')
@section('content')
<h1>Consignaciones</h1>
<div class="order-board">@forelse($lots as $lot)
<section class="panel"><h2>{{ $lot->product }} · partida #{{ $lot->id }}</h2><p>{{ $lot->supplier }} · saldo físico <strong>{{ $lot->quantity }}</strong></p>@can('stockRead',$case)<a href="{{ route('stock.trace',[$case,$lot->id]) }}">Trazabilidad de la partida</a>@endcan
@foreach($moves->get($lot->id,collect()) as $move)
@if(in_array($move->kind,['receipt','sale','sale_return','supplier_return','transfer_in','transfer_out','waste']))
<p>{{ ['receipt'=>'Recibido','sale'=>'Vendido','sale_return'=>'Reingreso de cliente','supplier_return'=>'Devuelto al proveedor','transfer_in'=>'Traslado recibido','transfer_out'=>'Traslado enviado','waste'=>'Merma'][$move->kind] }} · {{ $move->total }}</p>
@endif
@endforeach
@if($lot->commission_bps === null)
@can('posManage',$case)
<form class="form-stack" method="post" action="{{ route('stock.terms',[$case,$lot->id]) }}">@csrf
<label>Comisión acordada sobre precio sin impuesto (%)<input required type="number" name="commission" min="0" max="100" step=".01"></label>
<button class="btn">Guardar acuerdo</button></form>@endcan
@else
<p>Comisión {{ \App\Services\Operacion\Dinero::decimal($lot->commission_bps) }} %</p>
@can('posSell',$case)
@if($shift && $lot->active && $lot->price && $lot->quantity > 0 && app(\App\Services\Operacion\Kardex::class)->fitOn($lot,today()->toDateString()))
<form class="form-stack" method="post" action="{{ route('pos.charge',$case) }}">@csrf
<input type="hidden" name="shift" value="{{ $shift }}"><input type="hidden" name="key" value="{{ \Illuminate\Support\Str::uuid() }}">
<input type="hidden" name="lines[0][item]" value="{{ $lot->item_id }}"><input type="hidden" name="lines[0][version]" value="{{ $lot->version }}">
<input type="hidden" name="lines[0][lot]" value="{{ $lot->id }}"><input type="hidden" name="lines[0][consigned]" value="1">
<label>Cantidad a {{ \App\Services\Operacion\Dinero::decimal($lot->price) }} USD por unidad<input required name="lines[0][quantity]" type="number" min=".0001" max="{{ $lot->quantity }}" step=".0001"></label>
<label>Medio<select name="payments[0][method]"><option value="cash">Efectivo</option><option value="card">Tarjeta</option><option value="transfer">Transferencia</option></select></label>
<label>Importe aplicado USD<input required type="number" step=".01" min=".01" name="payments[0][applied]"></label>
<button class="btn">Cobrar consignación</button></form>
@endif @endcan
@endif
</section>
@empty<p class="empty">No hay partidas registradas en consignación.</p>@endforelse</div>
@include('layouts.pagination',['items'=>$lots])
@can('account',$case)
<section class="panel"><h2>Liquidaciones a proveedores</h2>
@forelse($balances as $supplier)
<p>{{ $supplier->name }} · pendiente {{ \App\Services\Operacion\Dinero::decimal($supplier->due) }} USD · comisión {{ \App\Services\Operacion\Dinero::decimal($supplier->commission) }} USD</p>
@if($supplier->due>0)<form class="form-stack" method="post" data-confirm="¿Liquidar el saldo de este proveedor y registrar la cuenta por pagar?" action="{{ route('stock.settle',[$case,$supplier->id]) }}">@csrf
<input type="hidden" name="key" value="{{ \Illuminate\Support\Str::uuid() }}">
<label>Vencimiento del pago<input type="date" required name="due_on" min="{{ today()->toDateString() }}"></label>
<button class="btn">Liquidar saldo</button></form>@endif
@empty<p>Sin movimientos pendientes.</p>@endforelse
@foreach($settlements as $settlement)<p>Liquidación #{{ $settlement->id }} · proveedor #{{ $settlement->supplier_id }} · {{ \App\Services\Operacion\Dinero::decimal($settlement->amount) }} USD · asiento #{{ $settlement->entry_id }}</p>@endforeach
@include('layouts.pagination',['items'=>$settlements])
</section>@endcan
@endsection
