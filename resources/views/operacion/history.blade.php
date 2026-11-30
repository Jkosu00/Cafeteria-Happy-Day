@extends('layouts.app')
@section('title','Historial de inventario')
@section('content')
@php($titles=['pedidos'=>'Pedidos','partidas'=>'Partidas','tandas'=>'Tandas'])
<header class="page-head"><div><h1>{{ $titles[$kind] }}</h1><p>Busca por producto, referencia, fecha o estado.</p></div><a class="btn btn-secondary" href="{{ route('stock.index',$case) }}">Volver a inventario</a></header>
<section class="panel">
<form class="form-row" method="get">
<label>Producto o referencia<input name="q" type="search" value="{{ $filters['q'] ?? '' }}" maxlength="120"></label>
<label>{{ ['pedidos'=>'Entrega prevista','partidas'=>'Fecha de recepción','tandas'=>'Fecha de preparación'][$kind] }}<input name="on" type="date" value="{{ $filters['on'] ?? '' }}"></label>
<label>Estado<select name="status"><option value="">Todos</option>@foreach($states as $key=>$name)<option value="{{ $key }}" @selected(($filters['status'] ?? '')===$key)>{{ $name }}</option>@endforeach</select></label>
<button class="btn btn-primary">Buscar</button>@if(request()->filled("q") || request()->filled("on") || request()->filled("status"))<a class="btn btn-secondary" href="{{ route('stock.history',[$case,$kind]) }}">Limpiar filtros</a>@endif
</form>
<div class="table-wrap"><table><thead><tr><th scope="col">Referencia</th><th scope="col">Descripción</th><th scope="col">Fecha</th><th scope="col">Estado</th></tr></thead><tbody>
@forelse($rows as $row)
<tr><th scope="row"><a href="{{ route(['pedidos'=>'stock.order','partidas'=>'stock.trace','tandas'=>'stock.preparation'][$kind],[$case,$row->id]) }}">#{{ $row->id }}</a></th>
<td>{{ $row->label }} @if($row->detail) · {{ $row->detail }} @endif @isset($row->quantity)<br>{{ $row->quantity }} {{ $row->unit }}@endisset</td>
<td>{{ \Illuminate\Support\Carbon::parse($row->day)->format('d/m/Y') }}</td><td>@if($kind==='partidas')<x-status :value="$row->status" />@else{{ $states[$row->status] }}@endif @if(isset($row->expires_on)) · Vence {{ $row->expires_on }} @endif</td></tr>
@empty<tr><td colspan="4">No se encontraron registros. Prueba con otra búsqueda.</td></tr>@endforelse
</tbody></table></div>
@include('layouts.pagination',['items'=>$rows])
</section>
@endsection

