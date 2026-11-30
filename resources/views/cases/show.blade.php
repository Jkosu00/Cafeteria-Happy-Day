@extends('layouts.app')
@section('title','Hoy')
@section('content')
@php
$money=fn($amount)=>'USD '.number_format((float)$amount,2);
$totalPay=$payables->sum(fn($doc)=>(float)$doc->balance());
$totalCollect=$receivables->sum(fn($doc)=>(float)$doc->balance());
@endphp
<header class="page-head hd-home-heading"><div><p class="hd-date">{{ ucfirst(now()->locale('es')->translatedFormat('l, j \d\e F')) }}</p><h1>Hoy en Happy Day</h1></div>
@if($periods->isNotEmpty())
<form method="get" class="hd-period-picker"><label>Periodo visible<select name="period">@foreach($periods as $month)<option value="{{ $month->id }}" @selected($period?->id===$month->id)>{{ ucfirst($month->label()) }}</option>@endforeach</select></label><button class="btn btn-secondary" aria-label="Ver periodo">Ver</button></form>
@endif
</header>
<div class="hd-shift">
<section class="hd-shift-main">
<div><img class="hd-shift-logo" src="{{ asset('identidad/logo-original.webp') }}" alt="Logo del pastel de Cafetería Happy Day" width="86" height="68">
<h2>Registra la jornada</h2><p>{{ $openToday ? 'Captura los movimientos del día y revisa los documentos por liquidar.' : 'Elige la fecha del comprobante o abre el mes de hoy para empezar a registrar.' }}</p>
@can('posSell',$case)
<a href="{{ route('pos.index',$case) }}" class="btn hd-shift-action"><x-icon name="plus" /> Abrir mostrador</a>
@elsecan('operate',$case)
<a href="{{ route('daily.form',[$case,'tipo'=>'sale']) }}" class="btn hd-shift-action"><x-icon name="plus" /> Registrar venta</a>
@endcan
@if(!$openToday) @can('account',$case)<a href="{{ route('periods.index',$case) }}" class="hd-shift-link">Abrir un periodo</a>@endcan @endif
</div>
<figure><img src="{{ asset('identidad/mostrador.webp') }}" alt="Mostrador de Cafetería Happy Day en Jocoro" width="1040" height="780" fetchpriority="high"><figcaption>Mostrador de Happy Day · GEM</figcaption></figure>
</section>
<aside class="hd-shift-side panel">
<h2>Por atender</h2>
<div class="hd-notice-list">
<a href="{{ route('daily.balances',[$case,'estado'=>'late']) }}"><span>Documentos vencidos</span><strong>{{ $lateCount }}</strong></a>
<a href="{{ $period ? route('periods.show',[$case,$period]) : route('periods.index',$case) }}"><span>Sin asiento en este periodo</span><strong>{{ $unresolved }}</strong></a>
<a href="{{ route('periods.index',$case) }}"><span>Cierres por revisar</span><strong>{{ $review }}</strong></a>
</div>
<a href="{{ route('daily.balances',$case) }}" class="btn btn-secondary hd-full">Consultar vencimientos</a>
</aside>
</div>
@can('operate',$case)
<div class="hd-quick-actions" aria-label="Registro rápido">
@foreach([['purchase','Registrar compra','Inventario y facturas','file-text','sage'],['expense','Registrar gasto','Servicios e insumos','receipt','peach'],['collect','Registrar cobro','Entradas de clientes','wallet','green'],['pay','Pagar factura','Saldos de proveedores','credit-card','rose']] as [$kind,$label,$hint,$icon,$tone])
<a href="{{ route('daily.form',[$case,'tipo'=>$kind]) }}"><span class="hd-quick-icon {{ $tone }}"><x-icon :name="$icon" /></span><span><strong>{{ $label }}</strong><small>{{ $hint }}</small></span></a>
@endforeach
</div>
@endcan
<div class="hd-state-grid">
<a href="{{ route('daily.balances',[$case,'tipo'=>'pay']) }}"><small>Por pagar</small><strong>{{ $money($totalPay) }}</strong><span>{{ $payables->count() }} documentos pendientes</span></a>
<a href="{{ route('daily.balances',[$case,'tipo'=>'collect']) }}"><small>Por cobrar</small><strong>{{ $money($totalCollect) }}</strong><span>{{ $receivables->count() }} documentos pendientes</span></a>
<a href="{{ $period ? route('periods.ledger',[$case,$period]) : route('periods.index',$case) }}"><small>Caja y bancos {{ $period ? '· '.ucfirst($period->label()) : '' }}</small><strong>{{ $cash ? $money(last($cash)['cash']) : 'Consultar mayor' }}</strong><span>{{ $cash ? 'Saldo acumulado en la fecha registrada' : 'Consulta los movimientos por cuenta' }}</span></a>
</div>
<div class="hd-home-ledgers">
<section class="panel"><div class="group-title"><h2>Movimientos recientes</h2>@if($period)<a href="{{ route('periods.show',[$case,$period]) }}">Abrir diario</a>@endif</div>
<div class="table-wrap"><table class="hd-ledger"><thead><tr><th scope="col">Concepto</th><th scope="col">Estado</th><th class="num" scope="col">USD</th></tr></thead><tbody>
@forelse($recent as $entry)
<tr><th scope="row"><a href="{{ route('entries.show',[$case,$entry]) }}">{{ $entry->description }}</a><br><small class="muted">{{ $case->scope==='demo' && $period->starts_on->format('Y-m')==='2026-09' ? 'Control mensual académico' : $entry->posted_on->format('d/m') }} @if($entry->movement?->dailyOperation?->party) · {{ $entry->movement->dailyOperation->party }} @endif</small></th>
<td><x-status :value="$entry->status" /></td><td class="num">{{ $entry->movement ? number_format((float)$entry->movement->amount,2) : '—' }}</td></tr>
@empty<tr><td colspan="3">Todavía no hay movimientos en este periodo.</td></tr>@endforelse
</tbody></table></div></section>
<section class="panel"><div class="group-title"><h2>Vencimientos próximos</h2><a href="{{ route('daily.balances',$case) }}">Ver todos</a></div>
@forelse($deadlines as $row)
<div class="hd-deadline"><div><strong>{{ $row->party }}</strong><small>{{ $row->due_on->lt(today()) ? 'Venció' : 'Vence' }} {{ $row->due_on->format('d/m/Y') }} · {{ $row->kind==='sale' ? 'Por cobrar' : 'Por pagar' }}</small></div><span>{{ $money($row->balance()) }}</span></div>
@empty<p class="empty">No hay vencimientos en las próximas dos semanas.</p>@endforelse
</section>
</div>
<div class="grid-2">
<section class="panel"><h2>Ventas y gastos</h2><p class="muted">USD por mes · asientos publicados.</p>
@if($timeline)<x-mini-chart title="Ventas y gastos por mes" :labels="array_column($timeline,'label')" :series="[['label'=>'Ventas','values'=>array_column($timeline,'income')],['label'=>'Gastos','values'=>array_column($timeline,'expense')]]" />
@else<p class="empty">Las series aparecen al publicar ventas o gastos.</p>@endif
</section>
<section class="panel"><div class="group-title"><h2>Evolución de caja y bancos</h2>@if($period)<a href="{{ route('periods.ledger',[$case,$period]) }}">Ver mayor</a>@endif</div>
@if($cash)<p class="muted">{{ ucfirst($period->label()) }} · importes publicados en USD.</p><x-mini-chart type="line" title="Evolución de caja y bancos" :labels="array_column($cash,'label')" :series="[['label'=>'Saldo acumulado','values'=>array_column($cash,'cash')]]" />
@else<p class="empty">La gráfica requiere movimientos de efectivo con fechas de operación.</p>@endif
</section>
<section class="panel"><div class="group-title"><h2>Vencimientos por proveedor</h2><a href="{{ route('daily.balances',[$case,'tipo'=>'pay']) }}">Ver facturas</a></div>
@if($vendorDue->isNotEmpty())<p class="muted">USD de facturas publicadas vencidas o por vencer en 14 días.</p><x-mini-chart title="Vencimientos por proveedor" :labels="$vendorDue->keys()->all()" :series="[['label'=>'Por pagar','values'=>$vendorDue->values()->all()]]" />
@else<p class="empty">No hay facturas por pagar vencidas o con vencimiento en los próximos 14 días.</p>@endif
</section>
</div>
@endsection

