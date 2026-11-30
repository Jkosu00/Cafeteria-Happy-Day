@extends('layouts.app')
@section('title','Diario')
@section('content')
<div class="breadcrumb"><a href="{{ route('periods.index',$case) }}">Periodos contables</a><x-icon name="chevron-right" /> {{ ucfirst($period->label()) }}</div>
<header class="page-head"><div><p class="eyebrow">REVISIÓN {{ $period->revision }}</p><h1>Diario de {{ $period->label() }}</h1><x-status :value="$period->status" /></div>
@can('account',$case)@if($period->status==='open')<a class="btn btn-primary" href="{{ route('operations.create',[$case,$period]) }}"><x-icon name="plus" /> Nueva operación</a>@endif @endcan
</header>
@include('contabilidad.period-nav')
@if($period->review_required)
<div class="notice notice-info" role="status"><x-icon name="info" /><div><strong>Revisa los saldos arrastrados</strong><p>Un asiento anterior cambió este cierre. Reabre, concilia y cierra nuevamente para generar evaluaciones vigentes.</p>
@foreach($impacts as $impact)<a href="{{ route('entries.show',[$case,$impact->entry]) }}">Ver corrección {{ $impact->entry->posted_on->format('d/m/Y') }}</a><br>@endforeach
</div></div>
@endif
@if($excluded->isNotEmpty())<details class="panel"><summary>Exclusiones documentadas</summary>@foreach($excluded as $movement)<p><strong>{{ $movement->description }}</strong> · {{ $movement->exclusion_reason }}</p>@endforeach</details>@endif
@include('contabilidad.imported-movements')
<section class="panel">
<h2>Asientos del periodo</h2>
<form class="form-row action-line no-print" method="get">
<label>Buscar movimiento<input type="search" name="q" value="{{ request('q') }}" placeholder="Concepto, referencia o proveedor"></label>
<label>Cuenta<select name="account"><option value="">Todas</option>@foreach($accounts as $account)<option value="{{ $account->id }}" @selected(request('account')==$account->id)>{{ $account->label() }}</option>@endforeach</select></label>
<label>Desde<input type="date" name="from" value="{{ request('from') }}"></label>
<label>Hasta<input type="date" name="to" value="{{ request('to') }}"></label>
<button class="btn btn-secondary"><x-icon name="filter" /> Filtrar</button>
</form>
<div class="table-wrap"><table><thead><tr><th scope="col">Número</th><th scope="col">Fecha</th><th scope="col">Concepto</th><th scope="col">Estado</th><th class="num" scope="col">Líneas</th></tr></thead><tbody>
@forelse($entries as $entry)
<tr><td>{{ $entry->number ? str_pad($entry->number,4,'0',STR_PAD_LEFT) : '—' }}</td><td>{{ $entry->posted_on->format('d/m/Y') }}</td><th scope="col"><a href="{{ route('entries.show',[$case,$entry,...request()->only(['q','account','from','to','page'])]) }}">{{ $entry->description }}</a><br><small class="muted">{{ \App\Models\Entry::kinds()[$entry->kind] }} @if($entry->movement) · {{ $entry->movement->reference }} @endif</small></th><td><x-status :value="$entry->status" /></td><td class="num">{{ $entry->lines_count }}</td></tr>
@empty<tr><td colspan="5">Sin movimientos para esta selección.</td></tr>@endforelse
</tbody></table></div>
@if($entries->hasPages())<div class="actions form-section">@if($entries->previousPageUrl())<a class="btn btn-secondary" href="{{ $entries->previousPageUrl() }}">Anterior</a>@endif @if($entries->nextPageUrl())<a class="btn btn-secondary" href="{{ $entries->nextPageUrl() }}">Siguiente</a>@endif</div>@endif
</section>
@can('account',$case)
<section class="panel"><h2>Estado del periodo</h2>
<p class="muted">El cierre requiere asientos publicados y conciliaciones resueltas. Reabrir crea una revisión del periodo.</p>
@php $actions=match($period->status){'open'=>['review'=>'Enviar a revisión'],'review'=>['close'=>'Cerrar periodo','return'=>'Devolver a abierto'],default=>['reopen'=>'Reabrir periodo']}; @endphp
@foreach($actions as $action=>$label)
<form method="post" action="{{ route('periods.transition',[$case,$period]) }}" class="form-row form-section" data-busy>@csrf
<input type="hidden" name="revision" value="{{ $period->revision }}"><input type="hidden" name="action" value="{{ $action }}">
@if(in_array($action,['return','reopen']))<label>Motivo<input name="reason" minlength="5" maxlength="500" required></label>@endif
<button class="btn btn-secondary">{{ $label }}</button>
</form>
@endforeach
</section>
@endcan
@endsection

