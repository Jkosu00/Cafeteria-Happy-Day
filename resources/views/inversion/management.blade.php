@extends('layouts.app')
@section('title','Recomendación de inversión')
@section('content')
<header class="page-head"><div><h1>Recomendación de inversión</h1><p>Consulta las versiones que Análisis ha presentado para decisión de la propietaria.</p></div></header>
@if($selected)
<section class="panel">
<form class="form-row" method="get" action="{{ route('investment.compare',$case) }}">
<label>Versión presentada<select onchange="window.location.href=this.value" aria-label="Versión presentada">
@foreach($runs as $run)<option value="{{ route('investment.compare',[$case,$run]) }}" @selected($selected->id===$run->id)>#{{ $run->id }} · {{ $run->scenarioVersion->name }}</option>@endforeach
</select></label></form>
<h2>{{ $summary['criterion'] }}</h2>
<p>{{ $summary['winner'] ? 'Opción que encabeza el criterio: '.$summary['winner'].'.' : 'La evaluación no tiene una opción ganadora confirmada.' }}</p>
<p>Consulta el informe y sus pendientes antes de registrar tu decisión.</p>
<a class="btn btn-secondary" href="{{ route('reports.defense',[$case,$selected]) }}">Consultar resumen y supuestos</a>
@if($approval)
<p>Decisión guardada para {{ $approval->alternative }} · {{ ['approve'=>'Aprobada','hold'=>'En espera','reject'=>'Rechazada'][$approval->decision] }} · {{ $approval->reason }}</p>
@else
<form class="form-row" action="{{ route('investment.approve',[$case,$selected]) }}" method="post" data-busy>@csrf
<label>Opción<select name="alternative">@foreach(array_keys($selected->scenarioVersion->snapshot['alternatives']) as $code)<option value="{{ $code }}">{{ $code }}</option>@endforeach</select></label>
<label>Decisión<select name="decision"><option value="hold">Dejar pendiente</option><option value="approve">Aprobar</option><option value="reject">Rechazar</option></select></label>
<label>Motivo<input name="reason" minlength="10" maxlength="1000" required></label>
<button class="btn btn-primary">Guardar decisión</button></form>
@endif
</section>
@else
<section class="panel"><p>La recomendación aparecerá aquí cuando Análisis presente su informe.</p></section>
@endif
@endsection

