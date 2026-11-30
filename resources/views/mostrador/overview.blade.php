@extends('layouts.app')
@section('title','Control diario')
@section('content')
@php($money=\App\Services\Operacion\Dinero::decimal(...))
@php($labels=['cash'=>'Efectivo','card'=>'Tarjeta','transfer'=>'Transferencia','credit'=>'Crédito'])
<header class="page-head"><div><h1>{{ request()->routeIs('accounting.home') ? 'Pendientes de conciliación' : 'Resumen del negocio' }}</h1><p>Ventas, cierres y pérdidas registrados para la fecha seleccionada.</p></div>
<form class="form-row" method="get"><label>Fecha<input name="on" type="date" value="{{ $date }}" required></label><button class="btn btn-secondary">Consultar día</button></form></header>
@if(!$periodOpen && $date===today()->toDateString())
<p class="notice notice-info">El periodo de hoy debe estar abierto para registrar ventas y recepciones.
@can('account',$case)<a href="{{ route('periods.index',$case) }}">Abrir periodo</a>@endcan</p>
@endif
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
@forelse($shifts as $shift)<article class="datum"><h3 id="turno-{{ $shift->id }}">{{ $shift->drawer }} · {{ $shift->cashier }}</h3>
<p>{{ ['open'=>'Abierto','review'=>'Revisión de diferencia','closed'=>'Cerrado'][$shift->status] }}</p>
@if($shift->status==='open')<p>Efectivo esperado USD {{ $money($active[$shift->id]['cash']) }}</p>@endif
@if($shift->closing)
@php($closure=json_decode($shift->closing,true))
<details><summary>Ver conteo y diferencias del turno #{{ $shift->id }}</summary>
@foreach($closure['difference'] as $method=>$difference)<p>{{ $labels[$method] }} · esperado USD {{ $money($closure['expected'][$method]) }} · contado USD {{ $money($closure['counted'][$method]) }} · diferencia USD {{ $money($difference) }}</p>@endforeach
</details>
@can('account',$case)
@if($shift->status==='closed')
@php($byMethod=$reviews->get($shift->id,collect())->keyBy('method'))
@foreach(['cash','card','transfer'] as $method)
@php($check=$byMethod->get($method))
<details><summary>{{ $labels[$method] }} · {{ !$check ? 'Pendiente' : ($check->expected===$check->observed ? 'Conciliado' : 'Diferencia por resolver') }}</summary>
<form class="form-row" action="{{ route('pos.tender.review',[$case,$shift->id]) }}" method="post" data-busy>@csrf
<input type="hidden" name="method" value="{{ $method }}">
<label>Importe verificado USD<input type="number" step=".01" min="0" name="observed" required value="{{ $money($check->observed ?? $closure['counted'][$method]) }}"></label>
<label>Respaldo en Archivo<input name="evidence" type="number" min="1" value="{{ $check?->evidence_id }}"></label>
<label>Resultado de revisión<input name="note" minlength="5" maxlength="500" value="{{ $check?->note }}" required></label>
<button class="btn btn-secondary">Guardar revisión</button></form></details>
@endforeach
@endif
@endcan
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
<div class="grid-2">
<section class="panel"><h2>Pagos próximos a proveedores</h2>
@forelse($due as $bill)<p>{{ $bill->party }} · USD {{ $bill->balance() }} · {{ $bill->due_on->format('d/m/Y') }}</p>
@empty<p class="empty">Sin obligaciones registradas para los próximos 14 días.</p>@endforelse
</section>
@can('posManage',$case)
<section class="panel"><div class="group-title"><h2>Qué comprar</h2><a href="{{ route('stock.suggestions',$case) }}">Revisar sugerencias</a></div>
@forelse($suggestions as $suggestion)<p><a href="{{ route('stock.suggestions',$case) }}#sugerencia-{{ $suggestion->id }}">{{ $suggestion->name }}</a> · Por decidir</p>
@empty<p class="empty">Consulta existencias y prepara una sugerencia cuando tengas un consumo y una entrega previstos.</p>@endforelse
</section>
@endcan
</div>
@can('posManage',$case)
<section class="panel"><h2>Solicitudes de devolución</h2>
@forelse($refunds as $refund)<article class="datum"><p><a href="{{ route('pos.ticket',[$case,$refund->sale_id]) }}">Venta #{{ $refund->sale_id }}</a> · {{ $refund->quantity }} unidades · {{ $refund->reason }}</p>
<form class="form-row" action="{{ route('pos.refund.review',[$case,$refund->id]) }}" method="post" data-busy>@csrf
<label>Decisión<select name="decision"><option value="approved">Aprobar y registrar reembolso</option><option value="rejected">Rechazar</option></select></label>
<label>Motivo<input name="reason" minlength="5" maxlength="500" required></label><button class="btn btn-secondary">Guardar decisión</button></form></article>
@empty<p class="empty">No hay solicitudes pendientes.</p>@endforelse
</section>
@endcan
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
<section class="panel"><h2>Qué productos dejan margen</h2><div class="table-wrap"><table><thead><tr><th scope="col">Producto</th><th scope="col">Unidades netas</th><th scope="col">Ingreso neto USD</th><th scope="col">Costo de venta USD</th><th scope="col">Merma por devolución USD</th><th scope="col">Margen USD</th><th scope="col">Cobertura</th></tr></thead><tbody>
@forelse($items as $item)<tr><th scope="row">{{ $item->name }}</th><td>{{ $item->sold }}</td><td>{{ $money($item->revenue) }}</td><td>{{ $money($item->cost) }}</td><td>{{ $money($item->waste) }}</td><td>{{ (int)$item->covered===(int)$item->lines ? $money($item->revenue-$item->cost-$item->waste) : 'Parcial' }}</td><td>{{ $item->covered }} de {{ $item->lines }} líneas</td></tr>
@empty<tr><td colspan="7">Las cifras aparecen al confirmar ventas o devoluciones.</td></tr>@endforelse
</tbody></table></div><p class="meta">Ingresos sin IVA. Las devoluciones afectan el día de su asiento. El margen descuenta el costo de venta y la merma por devolución.</p></section>
<section class="panel"><h2>Qué se perdió</h2><div class="table-wrap"><table><thead><tr><th scope="col">Producto</th><th scope="col">Causa</th><th scope="col">Cantidad</th><th scope="col">Valor USD</th></tr></thead><tbody>
@forelse($waste as $loss)<tr><th scope="row">{{ $loss->name }}</th><td>{{ ['storage'=>'Almacenamiento','display'=>'Exhibición','preparation'=>'Preparación','other'=>'Otra etapa'][$loss->loss_stage] ?? 'Etapa por confirmar' }} · {{ $loss->note }}</td><td>{{ $loss->lost }} {{ $loss->unit }}</td><td>{{ $money($loss->value) }}</td></tr>
@empty<tr><td colspan="4">No hay pérdidas registradas para esta fecha.</td></tr>@endforelse
</tbody></table></div></section></div>
<section class="panel"><h2>Tickets del día</h2><div class="table-wrap"><table><thead><tr><th scope="col">Venta</th><th scope="col">Estado</th><th scope="col">Total USD</th></tr></thead><tbody>
@forelse($sales as $sale)<tr><th scope="row"><a href="{{ route('pos.ticket',[$case,$sale->id]) }}">Venta #{{ $sale->id }}</a></th><td>{{ $sale->payment_state==='paid' ? 'Cobrada' : 'A crédito' }}</td><td>{{ $money($sale->total) }}</td></tr>
@empty<tr><td colspan="3">No hay ventas registradas.</td></tr>@endforelse
</tbody></table></div>@include('layouts.pagination',['items'=>$sales])</section>
@endsection
