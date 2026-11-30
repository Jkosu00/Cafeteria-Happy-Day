@extends('layouts.app')
@section('title','Cuentas por cobrar y pagar')
@section('content')
<header class="page-head"><div><h1>Cuentas por cobrar y pagar</h1><p>Consulta saldos, vencimientos y el historial de cada documento.</p></div>
@can('operate',$case)<div class="actions"><a class="btn btn-secondary" href="{{ route('daily.form',[$case,'tipo'=>'collect']) }}">Registrar cobro</a><a class="btn btn-primary" href="{{ route('daily.form',[$case,'tipo'=>'pay']) }}">Pagar factura</a></div>@endcan
</header>
<section class="panel"><form method="get" class="form-row action-line">
<label>Cliente o proveedor<input type="search" name="q" value="{{ request('q') }}" placeholder="Buscar por nombre"></label>
<label>Tipo<select name="tipo"><option value="">Todos</option><option value="pay" @selected(request('tipo')==='pay')>Por pagar</option><option value="collect" @selected(request('tipo')==='collect')>Por cobrar</option></select></label>
<label>Estado<select name="estado">@foreach(['open'=>'Pendientes','late'=>'Vencidos','paid'=>'Liquidados','all'=>'Todos'] as $key=>$label)<option value="{{ $key }}" @selected(request('estado','open')===$key)>{{ $label }}</option>@endforeach</select></label>
<button class="btn btn-secondary">Filtrar</button></form>
<div class="table-wrap"><table class="hd-ledger"><thead><tr><th scope="col">Documento</th><th scope="col">Vence</th><th scope="col">Tipo</th><th class="num" scope="col">Original USD</th><th class="num" scope="col">Saldo USD</th><th scope="col">Acción</th></tr></thead><tbody>
@forelse($items as $item)
@php
$entry=$item->movement->entries->firstWhere('reverses_id',null);
$balance=$item->balance();
$isCollection=$item->kind==='sale';
@endphp
<tr><th scope="row"><a href="{{ route('entries.show',[$case,$entry,'origen'=>'saldos',...request()->only(['q','tipo','estado','page'])]) }}">{{ $item->party }}</a><br><small class="muted">{{ $item->movement->description }}</small></th><td>{{ $item->due_on->format('d/m/Y') }}<br>@if((float)$balance>0 && $item->due_on->lt(today()))<span class="badge badge-bad">Vencido</span>@endif</td>
<td>{{ $isCollection ? 'Por cobrar' : 'Por pagar' }}</td><td class="num">{{ number_format((float)$item->amount,2) }}</td><td class="num"><strong>{{ number_format((float)$balance,2) }}</strong></td>
<td>@can('operate',$case)@if((float)$balance>0)<a href="{{ route('daily.form',[$case,'tipo'=>$isCollection ? 'collect' : 'pay','documento'=>$item->id]) }}">{{ $isCollection ? 'Registrar cobro' : 'Pagar factura' }}</a>@else Liquidado @endif @endcan</td></tr>
@empty<tr><td colspan="6">No hay documentos para esos filtros.</td></tr>@endforelse
</tbody></table></div>
@include('layouts.pagination',['items'=>$items])
</section>
@endsection

