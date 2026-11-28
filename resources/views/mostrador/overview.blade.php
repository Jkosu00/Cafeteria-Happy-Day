@extends('layouts.app')
@section('title','Control diario')
@section('content')
@php($money=\App\Services\Operacion\Dinero::decimal(...))
@php($labels=['cash'=>'Efectivo','card'=>'Tarjeta','transfer'=>'Transferencia','credit'=>'Crédito'])
<header class="page-head"><div><h1>Control diario</h1><p>Ventas, cierres y pérdidas registrados para la fecha seleccionada.</p></div>
<form class="form-row" method="get"><label>Fecha<input name="on" type="date" value="{{ $date }}" required></label><button class="btn btn-secondary">Consultar día</button></form></header>
<div class="hd-state-grid">
<div class="panel"><small>Ventas netas de devoluciones</small><strong>USD {{ $money($gross-$returns) }}</strong></div>
<div class="panel"><small>Devuelto durante el día</small><strong>USD {{ $money($returns) }}</strong></div>
<div class="panel"><small>Comprobantes académicos por revisar</small><strong>{{ $pending }}</strong></div>
</div>
<div class="grid-2">
<section class="panel"><h2>Cobro por medio</h2>
@foreach($labels as $method=>$label)<p>{{ $label }} · USD {{ $money((int)($tenders[$method] ?? 0)) }}</p>@endforeach
<p class="meta">Tickets y devoluciones de mostrador de {{ $date }}.</p>
</section>
<section class="panel"><h2>Turnos</h2>
@forelse($shifts as $shift)<article class="datum"><h3>{{ $shift->drawer }} · {{ $shift->cashier }}</h3>
<p>{{ ['open'=>'Abierto','review'=>'Revisión de diferencia','closed'=>'Cerrado'][$shift->status] }}</p>
@if($shift->status==='open')<p>Efectivo esperado USD {{ $money($active[$shift->id]['cash']) }}</p>@endif
@if($shift->closing)
@php($closure=json_decode($shift->closing,true))
@foreach($closure['difference'] as $method=>$difference)<p>{{ $labels[$method] }} · diferencia USD {{ $money($difference) }}</p>@endforeach
@if($closure['note'])<p>{{ $closure['note'] }}</p>@endif
@if(isset($closure['approval']))<p>Motivo de aprobación · {{ $closure['approval']['reason'] }}</p>@endif
@endif
@can('posManage',$case)
@if($shift->status==='review')
<form class="form-row" action="{{ route('pos.approve',[$case,$shift->id]) }}" method="post" data-busy>@csrf
<label>Motivo de aprobación<input name="reason" minlength="5" maxlength="500" required></label><button class="btn btn-primary">Aprobar diferencia</button></form>
@endif
@endcan
</article>@empty<p class="empty">No hay turnos para esta fecha.</p>@endforelse
</section></div>
@can('account',$case)
<section class="panel"><div class="group-title"><h2>Conciliar tarjeta con banco</h2><a href="{{ route('pos.history',$case) }}">Resúmenes históricos</a></div><form class="form-row" method="post" action="{{ route('pos.reconcile',$case) }}" data-busy>@csrf
<input type="hidden" name="key" value="{{ $key }}">
<label>Fecha del abono<input type="date" name="on" value="{{ $date }}" required></label>
<label>Liquidación bruta USD<input type="number" min=".01" step=".01" name="gross" required></label>
<label>Comisión USD<input type="number" min="0" step=".01" name="fee" required value="0"></label>
<label>Número de respaldo en Documentos<input type="number" min="1" name="evidence"></label>
<label>Concepto<input name="note" minlength="5" maxlength="500" required></label><button class="btn btn-secondary">Registrar abono</button>
</form></section>
@endcan
<div class="grid-2">
<section class="panel"><h2>Qué productos dejan margen</h2><div class="table-wrap"><table><thead><tr><th>Producto</th><th>Unidades</th><th>Ingreso USD</th><th>Costo USD</th><th>Margen USD</th><th>Cobertura</th></tr></thead><tbody>
@forelse($items as $item)<tr><th>{{ $item->name }}</th><td>{{ $item->sold }}</td><td>{{ $money($item->revenue) }}</td><td>{{ $money($item->cost) }}</td><td>{{ $item->covered===$item->lines ? $money($item->revenue-$item->cost) : 'Parcial' }}</td><td>{{ $item->covered }} de {{ $item->lines }} líneas</td></tr>
@empty<tr><td colspan="6">Las cifras aparecen al confirmar ventas.</td></tr>@endforelse
</tbody></table></div><p class="meta">Base de tickets sin IVA. Consulta las devoluciones en el comprobante.</p></section>
<section class="panel"><h2>Qué se perdió</h2><div class="table-wrap"><table><thead><tr><th>Producto</th><th>Causa</th><th>Cantidad</th><th>Valor USD</th></tr></thead><tbody>
@forelse($waste as $loss)<tr><th>{{ $loss->name }}</th><td>{{ $loss->note }}</td><td>{{ $loss->lost }} {{ $loss->unit }}</td><td>{{ $money($loss->value) }}</td></tr>
@empty<tr><td colspan="4">No hay pérdidas registradas para esta fecha.</td></tr>@endforelse
</tbody></table></div></section></div>
<section class="panel"><h2>Tickets del día</h2><div class="table-wrap"><table><thead><tr><th>Venta</th><th>Estado</th><th>Total USD</th></tr></thead><tbody>
@forelse($sales as $sale)<tr><th><a href="{{ route('pos.ticket',[$case,$sale->id]) }}">Venta #{{ $sale->id }}</a></th><td>{{ $sale->payment_state==='paid' ? 'Cobrada' : 'A crédito' }}</td><td>{{ $money($sale->total) }}</td></tr>
@empty<tr><td colspan="3">No hay ventas registradas.</td></tr>@endforelse
</tbody></table></div>@include('layouts.pagination',['items'=>$sales])</section>
@endsection
