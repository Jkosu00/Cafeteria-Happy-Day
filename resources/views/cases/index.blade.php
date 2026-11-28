@extends('layouts.app')
@section('title','Expedientes')
@section('content')
<header class="page-head"><div><p class="eyebrow">HAPPY DAY</p><h1>Expedientes</h1><p>Selecciona el espacio en el que quieres trabajar.</p></div></header>
<div class="grid-2">
    @forelse($cases as $item)
    <article class="panel workspace-card">
        <span class="feature-icon"><x-icon :name="$item->scope==='demo' ? 'flask-conical' : 'lock-keyhole'" /></span>
        <div><h2>{{ $item->name }}</h2><p>{{ $item->scope==='demo' ? 'Caso académico con un mes contable, un lote modelo y supuestos de inversión.' : 'Registros de la cafetería, evidencia privada y datos empresariales por completar.' }}</p></div>
        <a href="{{ route('cases.show',$item) }}" class="btn btn-primary">Abrir expediente</a>
    </article>
    @empty
    <div class="panel empty">Tu cuenta aún no tiene un expediente asignado.</div>
    @endforelse
</div>
@endsection

