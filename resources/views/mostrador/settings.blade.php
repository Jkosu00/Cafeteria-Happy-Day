@extends('layouts.app')
@section('title','Configuración de operación')
@section('content')
<header class="page-head"><div><h1>Configuración de operación</h1><p>Confirma la forma de trabajo, los dispositivos y los responsables del local.</p></div><a class="btn btn-secondary" href="{{ route('pos.index',$case) }}">Volver a mostrador</a></header>
<div class="grid-2">
<section class="panel"><h2>Cajas y diferencias</h2>
@foreach($registers as $drawer)<p>{{ $drawer->name }} · tolerancia USD {{ \App\Services\Operacion\Dinero::decimal($drawer->tolerance) }}</p>@endforeach
<form class="form-row" action="{{ route('pos.register',$case) }}" method="post" data-busy>@csrf
<label>Nombre de caja<input name="name" maxlength="80" required></label>
<label>Tolerancia USD<input name="tolerance" type="number" min="0" step=".01" value="0" required></label>
<button class="btn btn-secondary">Guardar caja</button></form>
</section>
@can('posSimulate',$case)
<section class="panel"><h2>Resultado de práctica</h2><p>Se aplica al próximo comprobante académico generado.</p>
<form class="form-row" action="{{ route('pos.simulate',$case) }}" method="post" data-busy>@csrf
<label>Próximo resultado<select name="mode" required>@foreach(['accept'=>'Aceptar','reject'=>'Rechazar para corregir','delay'=>'Demorar para recuperar'] as $mode=>$name)<option value="{{ $mode }}" @selected(($settings->next_simulation ?? 'accept')===$mode)>{{ $name }}</option>@endforeach</select></label>
<button class="btn btn-secondary">Guardar modo</button></form></section>
@endcan
</div>
<section class="panel"><h2>Datos por confirmar</h2>
<form class="form-stack" action="{{ route('pos.settings.save',$case) }}" method="post" data-busy>@csrf
@foreach($fields as $id=>$label)
@php($field=$facts[$id] ?? [])
<details @if($errors->has('facts.'.$id.'.source')) open @endif><summary>{{ $label }} · {{ ['pending'=>'Pendiente','estimated'=>'Estimado','documented'=>'Documentado'][$field['status'] ?? 'pending'] }}</summary>
<label>Información<input name="facts[{{ $id }}][value]" value="{{ old('facts.'.$id.'.value',$field['value'] ?? '') }}" maxlength="1500"></label>
<div class="form-row">
<label>Estado<select name="facts[{{ $id }}][status]">@foreach(['pending'=>'Pendiente','estimated'=>'Estimado','documented'=>'Documentado'] as $state=>$description)<option value="{{ $state }}" @selected(($field['status'] ?? 'pending')===$state)>{{ $description }}</option>@endforeach</select></label>
<label>Fecha<input name="facts[{{ $id }}][date]" type="date" value="{{ old('facts.'.$id.'.date',$field['date'] ?? '') }}"></label>
<label>Fuente<input name="facts[{{ $id }}][source]" value="{{ old('facts.'.$id.'.source',$field['source'] ?? '') }}" maxlength="500"></label>
<label>Responsable<input name="facts[{{ $id }}][responsible]" value="{{ old('facts.'.$id.'.responsible',$field['responsible'] ?? '') }}" maxlength="150"></label>
</div></details>
@endforeach
<button class="btn btn-primary">Guardar ficha operativa</button></form></section>
@endsection
