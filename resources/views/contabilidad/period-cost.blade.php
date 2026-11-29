@extends('layouts.app')
@section('title','Costos del periodo')
@section('content')
<div class="breadcrumb"><a href="{{ route('periods.index',$case) }}">Contabilidad</a><x-icon name="chevron-right" /> {{ ucfirst($period->label()) }}</div>
<header class="page-head"><div><h1>Costos del periodo</h1><p>{{ ucfirst($period->label()) }} · Costeo por proceso o costo unitario de una fuente.</p></div><a href="{{ route('periods.worksheet',[$case,$period]) }}" class="btn btn-secondary">Ver estados</a></header>
@include('contabilidad.period-nav')
<div class="hd-record-grid">
<section class="panel"><h2>Ficha de costos</h2>
@can('account',$case)
<form method="post" action="{{ route('periods.cost.store',[$case,$period]) }}" class="form-stack" data-period-cost data-busy>@csrf
<label>Método<select name="method"><option value="process" @selected(old('method',$record?->method)==='process')>Calcular con datos del periodo</option><option value="direct" @selected(old('method',$record?->method)==='direct')>Ingresar costo unitario respaldado</option></select></label>
<div data-method="direct"><label>Costo por porción USD<input type="number" min="0" step=".0001" name="unit_cost" value="{{ old('unit_cost',$record?->inputs['unit_cost'] ?? '') }}"></label></div>
<div data-method="process" class="form-stack">
<label>Materia prima<select name="material_method"><option value="direct" @selected(old('material_method',$record?->inputs['material_method'] ?? '')==='direct')>Conozco el consumo</option><option value="inventory" @selected(old('material_method',$record?->inputs['material_method'] ?? '')==='inventory')>Calcular a partir de inventarios</option></select></label>
<div data-condition-field="material_method" data-condition-value="direct"><label>Materia prima consumida USD<input type="number" min="0" step=".0001" name="material" value="{{ old('material',$record?->inputs['material'] ?? '') }}"></label></div>
<div class="form-row" data-condition-field="material_method" data-condition-value="inventory">
@foreach(['initial_material'=>'Inventario inicial','purchases'=>'Compras atribuibles','final_material'=>'Inventario final'] as $field=>$label)
<label>{{ $label }} USD<input type="number" name="{{ $field }}" min="0" step=".0001" value="{{ old($field,$record?->inputs[$field] ?? '') }}"></label>@endforeach</div>
<div class="form-row">@foreach(['labor'=>'Mano de obra directa','overhead'=>'Indirectos atribuibles','portions'=>'Porciones terminadas'] as $field=>$label)
<label>{{ $label }} {{ $field==='portions' ? '' : 'USD' }}<input type="number" name="{{ $field }}" min="{{ $field==='portions' ? 1 : 0 }}" step="{{ $field==='portions' ? 1 : .0001 }}" value="{{ old($field,$record?->inputs[$field] ?? '') }}"></label>@endforeach</div>
<label>Producción en proceso<select name="wip"><option value="no">No corresponde</option><option value="yes" @selected(old('wip',$record?->inputs['wip'] ?? '')==='yes')>Incluir saldos</option></select></label>
<div class="form-row" data-condition-field="wip" data-condition-value="yes">
@foreach(['initial_wip'=>'Producción en proceso inicial','final_wip'=>'Producción en proceso final'] as $field=>$label)<label>{{ $label }} USD<input type="number" name="{{ $field }}" min="0" step=".0001" value="{{ old($field,$record?->inputs[$field] ?? '') }}"></label>@endforeach</div>
</div>
<div class="form-row"><label>Origen<input name="origin" required maxlength="180" value="{{ old('origin',$record?->origin) }}" placeholder="Ej. Consumos y nómina del periodo"></label><label>Tipo de dato<select name="nature"><option value="estimated">Estimación</option><option value="documented" @selected(old('nature',$record?->nature)==='documented')>Documentado</option></select></label></div>
@include('evidence.select',['field'=>'evidence_id','selected'=>old('evidence_id',$record?->evidence_id)])
<label>Justificación<textarea name="note" maxlength="1000">{{ old('note',$record?->note) }}</textarea></label>
<button class="btn btn-primary">Guardar ficha de costos</button>
</form>
@else<p class="muted">La ficha se prepara desde una cuenta de contabilidad.</p>@endcan
</section>
<section class="panel hd-hint-panel"><h2>{{ $result && $result['missing'] ? 'Costo parcial' : 'Resultado del costeo' }}</h2>
@if(!$result)<p>Todavía no hay ficha. Guarda las cifras disponibles para ver el cálculo y lo que falta.</p>
@else
<div class="hd-result-tile"><small>Por porción</small><strong>{{ $result['unit']!==null ? 'USD '.number_format($result['unit'],2) : 'Pendiente' }}</strong></div>
@if($result['total']!==null)<p>Producción terminada · USD {{ number_format($result['total'],2) }}</p>
@elseif($result['partial']!==null)<p>Componentes conocidos · USD {{ number_format($result['partial'],2) }}</p>@endif
@if($result['missing'])<p>Pendiente de {{ mb_strtolower(implode(', ',$result['missing'])) }}.</p>@endif
<p>{{ $result['formula'] }}</p>
<p><x-status :value="$record->nature" /> {{ $record->origin }}</p>
@if($record->note)<p>{{ $record->note }}</p>@endif
@if($record->evidence && $files->contains('id', $record->evidence->id)) <a href="{{ route('evidence.download',[$case,$record->evidence]) }}">Ver respaldo</a>@endif
@endif
</section></div>
@endsection

