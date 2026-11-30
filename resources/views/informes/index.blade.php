@extends('layouts.app')
@section('title','Informes')
@section('content')
<header class="page-head"><div><h1>{{ auth()->user()->can('review',$case) ? 'Expediente de defensa' : 'Informes' }}</h1><p>Abre el cálculo de un indicador, contrástalo y guarda su informe.</p></div></header>
@if(!$run)
<section class="panel empty">{{ auth()->user()->can('evaluate',$case) ? 'Calcula una corrida para preparar informes.' : 'Aquí aparecerán las evaluaciones y sus comprobaciones.' }} @can('evaluate',$case)<a href="{{ route('investment.index',$case) }}">Abrir alternativas</a>@endcan</section>
@else
<div class="actions action-line">@foreach($runs->take(8) as $option)<a class="btn {{ $option->id===$run->id ? 'btn-primary' : 'btn-secondary' }}" href="{{ route('reports.index',[$case,'run'=>$option->id]) }}">{{ $option->scenarioVersion->name }}</a>@endforeach</div>
<div class="grid-2"><section class="panel"><h2>{{ $run->scenarioVersion->name }}</h2>
<p class="muted">Corrida #{{ $run->id }} · Motor {{ $run->engine_version }} · {{ $run->created_at->format('d/m/Y H:i') }}</p>
<div class="actions form-section"><a href="{{ route('investment.compare',[$case,$run]) }}" class="btn btn-secondary">Comparador</a><a href="{{ route('reports.csv',[$case,$run]) }}" class="btn btn-secondary">Flujos CSV</a><a href="{{ route('reports.defense',[$case,$run]) }}" class="btn btn-secondary">Modo defensa</a></div>
<details @if($errors->has('report')) open @endif><summary>{{ count($blockers) ? count($blockers).' condiciones pendientes para verificar' : 'Listo para emitir como verificado' }}</summary>
<ul>@foreach($blockers as $reason)<li>{{ $reason }}</li>@endforeach</ul></details>
@can('evaluate',$case)
<form action="{{ route('reports.store',[$case,$run]) }}" method="post" class="form-stack form-section" data-busy>@csrf
<div class="form-row"><label>Estado de emisión<select name="state"><option value="preliminary">Preliminar</option><option value="verified">Verificado</option></select></label>
<label>Audiencia<select name="audience"><option value="internal">Informe interno</option><option value="defense">Defensa anonimizada</option></select></label></div>
<button class="btn btn-primary"><x-icon name="file-text" /> Guardar informe PDF</button></form>
@endcan
</section><section class="panel"><h2>Informes emitidos</h2>
<div class="table-wrap"><table><thead><tr><th scope="col">Informe</th><th scope="col">Estado</th><th scope="col">Archivo</th></tr></thead><tbody>
@forelse($reports as $report)
<tr><th scope="row">#{{ $report->id }} · {{ $report->audience==='internal' ? 'Interno' : 'Defensa' }}<br><small>{{ $report->created_at->format('d/m/Y') }} · Corrida #{{ $report->run_id }}</small></th><td><x-status :value="$report->state" />@if($superseded[$report->id]['stale'] ?? false)<br><small class="muted">Revisión anterior</small>@endif @if($replacement=$superseded[$report->id]['later'] ?? null)<br><a href="{{ route('reports.pdf',[$case,$replacement]) }}">Ver revisión #{{ $replacement->id }}</a>@endif</td><td><a href="{{ route('reports.pdf',[$case,$report]) }}">Descargar PDF</a></td></tr>
@empty<tr><td colspan="3">Aún no hay informes emitidos.</td></tr>@endforelse
</tbody></table></div></section></div>
<section class="panel"><h2>Verificación cruzada</h2><p class="muted">Diferencia = aplicación − memoria independiente. Ingresa la TIR en puntos porcentuales (por ejemplo, 26.97).</p>
<div class="table-wrap form-section"><table><thead><tr><th scope="col">Opción</th><th scope="col">Indicador</th><th scope="col">Unidad</th><th class="num" scope="col">Aplicación</th><th class="num" scope="col">Manual</th><th class="num" scope="col">Diferencia</th><th scope="col">Estado</th></tr></thead><tbody>
@foreach($options as $code=>$name)
@foreach($currentScores->get($code,[]) as $key=>$metric)
@php
$score=$metric['value'];
$label=$metric['label'];
$unit=$metric['unit'];
$control=$controls->get("$code.$key");
$decimals=$unit==='razón' ? 4 : 2;
@endphp
<tr><th scope="row">{{ $name }}</th><td><a href="{{ route('investment.compare',[$case,$run]) }}#detalle-{{ $code }}">{{ $label }} · Ver cálculo</a></td><td>{{ $unit }}<br><small>Tolerancia {{ $metric['tolerance'] }}</small></td><td class="num">{{ $score===null ? '—' : number_format($score,$decimals) }}</td>
<td class="num">{{ $control && !$control->indeterminate ? number_format((float)$control->manual,$decimals) : '—' }}</td><td class="num">{{ $control && !$control->indeterminate ? number_format((float)$control->difference,5) : '—' }}</td>
<td>@if($control)<x-status :value="$control->within_tolerance ? 'pass' : 'fail'" /> <small>@if(isset($visibleEvidence[$control->evidence_id])) Anexo {{ $control->evidence_id }} · @endif {{ $control->reviewer?->name }} · {{ $control->created_at->format('d/m/Y H:i') }}</small>
<details><summary>Procedimiento</summary><p>{{ $control->procedure }}</p></details>
@else{{ $metric['status']==='missing' ? 'Cálculo pendiente' : ($metric['status']==='indeterminate' ? 'Indeterminado · requiere justificación' : 'Pendiente de contraste') }}@endif</td></tr>
@endforeach @endforeach
</tbody></table></div>
@can('review',$case)
@if(auth()->id()!==$run->user_id)
<details @if(old('indicator')) open @endif><summary>Registrar memoria independiente</summary>
<p class="muted">Adjunta la memoria en <a href="{{ route('evidence.index',$case) }}">Evidencias</a> con clase «Memoria independiente» y transcribe el resultado sobre los mismos supuestos.</p>
<form action="{{ route('reports.control',[$case,$run]) }}" method="post" class="form-stack form-section" data-busy>@csrf
<div class="form-row"><label>Alternativa<select name="alternative">@foreach($options as $code=>$label)<option value="{{ $code }}" @selected(old('alternative')===$code)>{{ $label }}</option>@endforeach</select></label>
<label>Indicador<select name="indicator">@foreach($currentScores->reduce(fn($all,$metrics)=>array_replace($all,array_filter($metrics,fn($metric)=>$metric['status']!=='missing')),[]) as $key=>$metric)<option value="{{ $key }}" @selected(old('indicator')===$key)>{{ str_contains($key,'_delta_') ? (str_starts_with($key,'tir') ? 'TIR incremental' : 'ΔVPN')." frente a ".explode(':',$key)[1].(str_contains($key,'_after:') ? ' · Después de impuesto' : ' · Antes de impuesto') : $metric['label'] }}</option>@endforeach</select></label>
<label>Resultado manual<input name="manual" type="number" step="any" value="{{ old('manual') }}"></label></div>
<label><input type="checkbox" name="indeterminate" value="1" @checked(old('indeterminate'))> Indeterminado (deja el resultado vacío y justifica en el procedimiento)</label>
@include('evidence.select',['field'=>'evidence_id','required'=>true,'selected'=>old('evidence_id')])
<label>Fórmula, sustitución, factor y tabla anual<textarea name="procedure" required minlength="12" maxlength="4000">{{ old('procedure') }}</textarea></label>
<label>Explicación de la diferencia (obligatoria si supera la tolerancia)<textarea name="explanation" maxlength="1500">{{ old('explanation') }}</textarea></label>
<button class="btn btn-primary">Guardar resultado de control</button></form></details>
@endif
@endcan
</section>
@endif
@endsection

