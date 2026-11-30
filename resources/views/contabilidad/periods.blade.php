@extends('layouts.app')
@section('title','Contabilidad')
@section('content')
<header class="page-head"><div><h1>Contabilidad</h1><p>Abre, revisa o concilia un periodo y consulta sus movimientos.</p></div><div class="actions">
<a class="btn btn-secondary" href="{{ route('daily.balances',$case) }}">Saldos y vencimientos</a>
@can('operate',$case)<a class="btn btn-primary" href="{{ route('daily.form',[$case,'tipo'=>'purchase']) }}">Registrar compra</a>@endcan
</div></header>
<div class="hd-record-grid">
<section class="panel"><h2>Periodos contables</h2>
<form class="form-row action-line" method="get"><label>Año<input name="year" type="number" min="1900" max="2200" value="{{ request('year') }}"></label>
<label>Estado<select name="status"><option value="">Todos</option>@foreach(['open'=>'Abiertos','review'=>'En revisión','closed'=>'Cerrados','impact'=>'Con correcciones pendientes'] as $key=>$label)<option value="{{ $key }}" @selected(request('status')===$key)>{{ $label }}</option>@endforeach</select></label>
<button class="btn btn-secondary">Filtrar periodos</button></form>
<div class="table-wrap"><table><thead><tr><th scope="col">Periodo</th><th scope="col">Estado</th><th class="num" scope="col">Asientos</th></tr></thead><tbody>
@forelse($periods as $period)
<tr><th scope="row"><a href="{{ route('periods.show',[$case,$period]) }}">{{ ucfirst($period->label()) }}</a><br><small class="muted">Revisión {{ $period->revision }} @if($case->scope==='demo' && $period->starts_on->format('Y-m')==='2026-09') · Control académico @elseif($case->scope==='demo' && $period->starts_on->format('Y-m')==='2026-10') · Operación sintética @endif</small></th><td><x-status :value="$period->status" /> @if($period->review_required)<span class="badge badge-warm">Arrastre por revisar</span>@endif</td><td class="num">{{ $period->entries_count }}</td></tr>
@empty<tr><td colspan="3">Todavía no hay periodos.</td></tr>@endforelse
</tbody></table></div>@include('layouts.pagination',['items'=>$periods])</section>
@can('account',$case)
<section class="panel"><h2>Abrir un periodo</h2>
<form action="{{ route('periods.store',$case) }}" method="post" class="form-stack" data-busy>@csrf
<label>Mes contable<input type="month" name="month" value="{{ old('month',now()->format('Y-m')) }}" required></label>
<button class="btn btn-primary"><x-icon name="calendar-plus" /> Abrir periodo</button></form></section>
@endcan
</div>
@endsection

