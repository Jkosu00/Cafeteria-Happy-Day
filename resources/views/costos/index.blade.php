@extends('layouts.app')
@section('title','Costos por lote')
@section('content')
<header class="page-head"><div><p class="eyebrow">PRODUCCIÓN</p><h1>Costos por lote</h1><p>Consulta el consumo de materiales, el costo por porción y la merma del proceso.</p></div></header>
<section class="panel"><h2>Lotes registrados</h2><div class="table-wrap"><table><thead><tr><th scope="col">Lote</th><th scope="col">Receta</th><th scope="col">Elaboración</th><th class="num" scope="col">Porciones aptas</th></tr></thead><tbody>
@forelse($batches as $batch)
<tr><th scope="row"><a href="{{ route('costs.show',[$case,$batch]) }}">{{ $batch->code }}</a></th><td>{{ $batch->recipe->name }} · V{{ $batch->recipe->version }}</td><td>{{ $batch->made_on->format('d/m/Y') }}</td><td class="num">{{ $batch->portions }}</td></tr>
@empty<tr><td colspan="4">Todavía no hay lotes en este expediente.</td></tr>@endforelse
</tbody></table></div></section>
@can('account',$case)
<div class="grid-2">
<section class="panel"><h2>Nueva receta</h2><form method="post" class="form-stack" action="{{ route('costs.recipe',$case) }}" data-busy>@csrf
<label>Nombre de receta<input name="name" required maxlength="150" value="{{ old('name') }}"></label>
<label>Costo estándar de referencia por porción USD<input name="standard_portion" type="number" min="0" step=".000001" value="{{ old('standard_portion') }}"></label>
<label>Ficha estándar e instrucciones<textarea name="instructions" maxlength="2000">{{ old('instructions') }}</textarea></label>
<button class="btn btn-secondary">Crear versión de receta</button></form></section>
<section class="panel"><h2>Registrar lote</h2>
@if($recipes->isEmpty() || $periods->isEmpty())<p class="empty">Crea una receta y abre un <a href="{{ route('periods.index',$case) }}">periodo contable</a> para registrar el lote.</p>
@else
<form method="post" class="form-stack" action="{{ route('costs.store',$case) }}" data-busy>@csrf
<div class="form-row"><label>Código del lote<input name="code" required maxlength="100" value="{{ old('code') }}"></label>
<label>Fecha de elaboración<input type="date" name="made_on" required value="{{ old('made_on',now()->toDateString()) }}"></label></div>
<div class="form-row"><label>Receta<select name="recipe_id" required>@foreach($recipes as $recipe)<option value="{{ $recipe->id }}" @selected(old('recipe_id')==$recipe->id)>{{ $recipe->name }} · V{{ $recipe->version }}</option>@endforeach</select></label>
<label>Periodo<select name="period_id" required>@foreach($periods as $period)<option value="{{ $period->id }}" @selected(old('period_id')==$period->id)>{{ ucfirst($period->label()) }}</option>@endforeach</select></label></div>
<div class="form-row"><label>Porciones aptas<input name="portions" type="number" min="1" required value="{{ old('portions') }}"></label><label>Peso procesado kg<input name="processed_kg" type="number" min=".000001" step=".000001" required value="{{ old('processed_kg') }}"></label></div>
@include('evidence.select',['field'=>'evidence_id','selected'=>old('evidence_id')])
<details><summary>Producción en proceso</summary><div class="form-row">
<label>Unidades en proceso<input name="wip_units" type="number" min="0" value="{{ old('wip_units') }}"></label>
<label>Materiales incorporados %<input name="wip_material" type="number" min="0" max="100" step=".01" value="{{ old('wip_material') }}"></label>
<label>Avance de conversión %<input name="wip_conversion" type="number" min="0" max="100" step=".01" value="{{ old('wip_conversion') }}"></label></div></details>
<details><summary>Controles programados por etapa</summary><div class="form-row">
@foreach(\App\Models\Batch::stages() as $key=>$label)<label>{{ $label }}<input name="planned_controls[{{ $key }}]" type="number" min="0" max="300" value="{{ old('planned_controls.'.$key,0) }}"></label>@endforeach
</div></details>
<label>Observación<textarea name="note" maxlength="1200">{{ old('note') }}</textarea></label>
<button class="btn btn-primary"><x-icon name="plus" /> Registrar lote</button>
</form>@endif
</section>
</div>
@endcan
@endsection

