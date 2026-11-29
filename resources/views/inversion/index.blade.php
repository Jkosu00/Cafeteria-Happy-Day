@extends('layouts.app')
@section('title','Preparar inversión')
@section('content')
@php $criteria=\App\Models\InvestmentDecision::criteria(); @endphp
<header class="page-head"><div><h1>Decisiones de inversión</h1><p>Define el servicio y compara las opciones con la misma base.</p></div>
<a class="btn btn-primary" href="{{ $recent ? route('investment.compare',[$case,$recent]) : route('investment.compare',$case) }}"><x-icon name="chart-no-axes-combined" /> Comparar opciones</a></header>
<div class="hd-option-picker" aria-label="Decisiones del expediente">
@foreach($decisions as $item)<a href="{{ route('investment.index',[$case,'decision'=>$item->id]) }}" class="btn {{ $decision?->id===$item->id ? 'btn-primary' : 'btn-secondary' }}">{{ \Illuminate\Support\Str::limit($item->title,65) }}</a>@endforeach
</div>
@can('evaluate',$case)
<details class="panel"><summary>Nueva decisión</summary>
<form method="post" action="{{ route('decisions.store',$case) }}" class="form-stack" data-busy>@csrf
<label>¿Qué decisión necesitas tomar?<input name="title" maxlength="170" value="{{ old('title') }}" required></label>
<label>Servicio requerido<textarea name="required_service" maxlength="2000" required>{{ old('required_service') }}</textarea></label>
<label>Criterio de comparación<select name="criterion">@foreach($criteria as $key=>$label)<option value="{{ $key }}">{{ $label }}</option>@endforeach</select></label>
<button class="btn btn-primary">Crear decisión</button></form></details>
@endcan
@if($decision)
<section class="hd-inv-hero">
<div class="hd-scenario"><small>Servicio requerido</small><h2>{{ $decision->title }}</h2><p>{{ $decision->required_service }}</p></div>
<div class="panel"><h2>Regla de comparación</h2><p><strong>{{ $criteria[$decision->criterion] }}</strong></p>
<p>Referencia · {{ $alternatives->firstWhere('code',$decision->reference_code)?->name ?? 'Pendiente' }}</p>
@can('evaluate',$case)
<details><summary>Editar decisión y referencia</summary><form method="post" action="{{ route('decisions.update',[$case,$decision]) }}" class="form-stack" data-busy>@csrf @method('PATCH')
<label>Decisión<input name="title" required maxlength="170" value="{{ $decision->title }}"></label>
<label>Servicio requerido<textarea name="required_service" required maxlength="2000">{{ $decision->required_service }}</textarea></label>
<label>Criterio<select name="criterion">@foreach($criteria as $key=>$label)<option value="{{ $key }}" @selected($decision->criterion===$key)>{{ $label }}</option>@endforeach</select></label>
<label>Alternativa de referencia<select name="reference_code"><option value="">Selecciona una opción</option>@foreach($alternatives->whereNull('archived_at') as $option)<option value="{{ $option->code }}" @selected($option->code===$decision->reference_code)>{{ $option->name }}</option>@endforeach</select></label>
<button class="btn btn-primary">Guardar decisión</button></form></details>
@endcan
</div></section>
<div class="section-head"><div><h2>Opciones</h2><p>{{ $alternatives->whereNull('archived_at')->count() }} activas</p></div></div>
@can('evaluate',$case)
<details class="panel"><summary>Agregar opción</summary>
<form method="post" action="{{ route('decisions.option',[$case,$decision]) }}" class="form-stack" data-busy>@csrf
<div class="form-row"><label>Nombre<input name="name" maxlength="120" required placeholder="Ej. Reparar el congelador actual"></label>
<label>Duplicar datos de<select name="copy_from"><option value="">Empezar desde cero</option>@foreach($alternatives as $item)<option value="{{ $item->id }}">{{ $item->name }}</option>@endforeach</select></label></div>
<label>Qué incluye<textarea name="package" maxlength="2000" required></textarea></label>
<label class="check"><input type="checkbox" name="zero_baseline" value="1"> Usar flujo incremental cero</label>
<button class="btn btn-primary">Guardar opción</button></form></details>
@endcan
<div class="hd-option-grid">
@forelse($alternatives->whereNull('archived_at') as $alternative)
@php
$code=$alternative->code;
$checkMap=$alternative->checks->keyBy('criterion');
$primary=$inputs->get("alt.$code.investment");
$saving=$alternative->savings;
@endphp
<section class="panel" id="alt-{{ $alternative->id }}">
<div class="group-title"><h2>{{ $alternative->name }}</h2>@if($code===$decision->reference_code)<span class="badge badge-good">Referencia elegida</span>@endif</div>
<p>{{ $alternative->package }}</p>
<p class="meta">{{ $alternative->zero_baseline ? 'Flujo incremental cero' : ($primary?->value!==null ? 'Inversión capturada · USD '.number_format((float)$primary->value,2) : ($alternative->reference_budget!==null ? 'Presupuesto de referencia · USD '.number_format((float)$alternative->reference_budget,2) : 'Inversión por completar')) }}</p>
@can('evaluate',$case)
@if(!$alternative->zero_baseline)
@include('inversion.savings')
@endif
<details @if((int)old('editing')===$alternative->id) open @endif><summary>Editar costos, alcance y factibilidad</summary>
<form action="{{ route('investment.update',[$case,$alternative]) }}" method="post" class="form-stack" data-busy>@csrf @method('PATCH')
<input type="hidden" name="version" value="{{ $alternative->version }}"><input type="hidden" name="editing" value="{{ $alternative->id }}">
<label>Nombre<input name="name" required maxlength="120" value="{{ (int)old('editing')===$alternative->id ? old('name') : $alternative->name }}"></label>
<label>Qué incluye<textarea name="package" required maxlength="2000">{{ (int)old('editing')===$alternative->id ? old('package') : $alternative->package }}</textarea></label>
<input type="hidden" name="zero_baseline" value="0"><label class="check"><input type="checkbox" name="zero_baseline" value="1" @checked($alternative->zero_baseline)> Usar flujo incremental cero</label>
@if(!$alternative->zero_baseline)
<p class="meta">Registra el total inicial o completa compra, instalación y otros desembolsos. Escribe 0 si el costo se midió como cero o no aplica y documenta el motivo.</p>
@foreach(collect(\App\Models\Alternative::fields())->except(['benefit','baseline_kg','baseline_loss','pilot_kg','pilot_loss','annual_kg','avoidable_kg_cost']) as $key=>[$label,$unit,$dependency])
@php
$datum=$inputs->get("alt.$code.$key");
$fieldPrefix="fields.$key";
$recover=(int)old('editing')===$alternative->id;
@endphp
<details @if($recover && $errors->has($fieldPrefix.'.value')) open @endif><summary>{{ $label }} · {{ $datum?->value===null ? 'Pendiente' : number_format((float)$datum->value,2).' '.$unit }}</summary>
<p class="muted">{{ $dependency }}</p>
<div class="form-row form-section"><label>Valor ({{ $unit }})<input name="fields[{{ $key }}][value]" type="number" min="0" step="any" value="{{ $recover ? old($fieldPrefix.'.value',$datum?->value) : $datum?->value }}"></label>
<label>Naturaleza<select name="fields[{{ $key }}][nature]">@foreach(['estimated'=>'Estimación','documented'=>'Documentado','pending'=>'Pendiente'] as $status=>$text)<option value="{{ $status }}" @selected(($recover ? old($fieldPrefix.'.nature',$datum?->nature) : $datum?->nature)===$status && ($datum?->value!==null || $datum?->ledger_source!==null))>{{ $text }}</option>@endforeach</select></label>
<label>Vigencia<input type="date" name="fields[{{ $key }}][date]" value="{{ $recover ? old($fieldPrefix.'.date',$datum?->effective_on?->toDateString()) : $datum?->effective_on?->toDateString() }}"></label></div>
<label>Origen o justificación<input name="fields[{{ $key }}][note]" maxlength="1000" value="{{ $recover ? old($fieldPrefix.'.note',$datum?->note) : $datum?->note }}"></label>
@if(in_array($key,\App\Models\Alternative::LEDGER_COSTS,true) && auth()->user()->can('bookRead',$case))
<div class="form-row"><label>Cuenta de gasto del período elegido<select name="fields[{{ $key }}][ledger_account]"><option value="">Usar valor capturado</option>
@foreach($costAccounts as $account)<option value="{{ $account->id }}" @selected($account->id==($recover ? old($fieldPrefix.'.ledger_account',$datum?->ledger_source['account_id'] ?? null) : ($datum?->ledger_source['account_id'] ?? null)))>{{ $account->label() }}</option>@endforeach
</select></label>
<label>Factor de atribución y anualización<input name="fields[{{ $key }}][ledger_factor]" type="number" min=".000001" max="366" step=".000001" value="{{ $recover ? old($fieldPrefix.'.ledger_factor',$datum?->ledger_source['factor'] ?? '') : ($datum?->ledger_source['factor'] ?? '') }}"></label></div>
<p class="muted">La cuenta elegida sustituye el importe capturado. Justifica el factor, incluida la proporción del gasto atribuible a esta alternativa.</p>
@endif
<label>Respaldos<select name="fields[{{ $key }}][sources][]" multiple size="2">@foreach($files as $file)<option value="{{ $file->id }}" @selected(in_array($file->id,$recover ? old($fieldPrefix.'.sources',[]) : ($datum?->evidence->modelKeys() ?? [])))>#{{ $file->id }} · {{ $file->title }}</option>@endforeach</select></label>
</details>
@endforeach
@endif
<details><summary>Factibilidad y equivalencia del servicio</summary>
@foreach(\App\Models\Alternative::criteria() as $key=>$criterion)
@php $check=$checkMap->get($key); @endphp
<div class="datum"><h3>{{ $criterion }}</h3>
<div class="form-row"><label>Estado<select name="checks[{{ $key }}][state]">@foreach(['pending'=>'Pendiente','pass'=>'Cumple','fail'=>'Incumple'] as $state=>$label)<option value="{{ $state }}" @selected($state===$check?->state)>{{ $label }}</option>@endforeach</select></label>
<label>Fecha<input type="date" name="checks[{{ $key }}][date]" value="{{ $check?->checked_on?->toDateString() }}"></label></div>
<div class="form-row form-section"><label>Justificación<input name="checks[{{ $key }}][note]" maxlength="1000" value="{{ $check?->note }}"></label>
@include('evidence.select',['field'=>"checks[$key][evidence_id]",'selected'=>$check?->evidence_id])</div></div>
@endforeach
</details>
<button class="btn btn-primary">Guardar cambios</button></form></details>
@include('inversion.assets')
@if($alternative->batch)<details><summary>Respaldo histórico</summary><a href="{{ route('costs.show',[$case,$alternative->batch]) }}">Ver lote {{ $alternative->batch->code }}</a></details>@endif
@if($code!==$decision->reference_code)
<details><summary>Archivar opción</summary><form method="post" action="{{ route('decisions.archive',[$case,$alternative]) }}">@csrf @method('PATCH')<button class="btn btn-secondary">Archivar {{ $alternative->name }}</button></form></details>
@endif
@endcan
</section>
@empty <p class="panel empty">Agrega dos opciones para poder compararlas.</p> @endforelse
</div>
@if($alternatives->whereNotNull('archived_at')->isNotEmpty())
<details class="panel"><summary>Opciones archivadas</summary>
@foreach($alternatives->whereNotNull('archived_at') as $option)
<form class="form-row datum" method="post" action="{{ route('decisions.archive',[$case,$option]) }}">@csrf @method('PATCH')<strong>{{ $option->name }}</strong>@can('evaluate',$case)<button class="btn btn-secondary">Restaurar opción</button>@endcan</form>
@endforeach</details>
@endif
@can('evaluate',$case)
@if($alternatives->whereNull('archived_at')->count()>=2)
<section class="panel" id="evaluacion"><h2>Calcular escenario</h2>
<form method="post" class="form-stack" action="{{ route('investment.run',$case) }}" data-busy>@csrf
<input type="hidden" name="decision_id" value="{{ $decision->id }}">
<div class="form-row"><label>Nombre del escenario<input name="name" required maxlength="100" value="{{ old('name','Escenario base') }}"></label>
<label>Periodo de respaldo<select name="period_id"><option value="">Sin periodo cerrado · preliminar</option>@foreach($periods as $period)<option value="{{ $period->id }}" @selected(old('period_id')==$period->id)>{{ ucfirst($period->label()) }} · revisión {{ $period->revision }}</option>@endforeach</select></label>
<label>Horizonte (años)<input type="number" min="1" max="50" name="years" required value="{{ old('years',5) }}"></label>
<label>Perspectiva<select name="perspective"><option value="economic" @selected(old('perspective')==='economic')>Económica, incluye oportunidad</option><option value="cash" @selected(old('perspective')==='cash')>Caja, incluye desembolsos</option></select></label></div>
<div class="form-row"><label>TMAR %<input name="rate" type="number" step="any" required value="{{ old('rate',$inputs->get('rate')?->value) }}"></label>
<label>Impuesto de simulación %<input name="tax_rate" type="number" min="0" max="100" step="any" value="{{ old('tax_rate',$inputs->get('tax')?->value) }}"></label></div>
<details @if($errors->has('inflation') || $errors->has('compounds')) open @endif><summary>Equivalencias de tasa</summary>
<div class="form-row"><label>Convención<select name="rate_basis">@foreach(['real'=>'Real efectiva anual','nominal_effective'=>'Nominal efectiva anual','nominal_compounded'=>'Nominal anual capitalizable'] as $key=>$label)<option value="{{ $key }}" @selected(old('rate_basis')===$key)>{{ $label }}</option>@endforeach</select></label>
<label>Inflación anual %<input name="inflation" type="number" step="any" value="{{ old('inflation') }}"></label>
<label>Capitalizaciones anuales<input name="compounds" type="number" min="1" max="365" value="{{ old('compounds') }}"></label></div></details>
<button class="btn btn-primary"><x-icon name="calculator" /> Comparar opciones</button>
</form></section>
@endif
@endcan
@endif
<section class="panel"><h2>Costos de tandas y merma observada</h2>
<p>Usa los respaldos y la unidad de medida para justificar supuestos. Solo la pérdida de almacenamiento puede respaldar un ahorro atribuible al congelador.</p>
<div class="grid-2"><div><h3>Tandas con rendimiento</h3>
@forelse($preparations as $batch)<p><a href="{{ route('stock.preparation',[$case,$batch->id]) }}">#{{ $batch->id }} · {{ $batch->label }}</a> · {{ $batch->portions }} porciones
@if((float)$batch->portions>0) · {{ $batch->conversion_cost===null ? 'Materiales por porción' : 'Costo por porción' }} USD {{ number_format(($batch->material_cost+($batch->conversion_cost ?? 0))/100/(float)$batch->portions,2) }}@endif</p>
@empty<p>Cuando Cocina confirme una tanda, su costo aparecerá aquí.</p>@endforelse
</div><div><h3>Últimos 30 días</h3>
@forelse($storageLosses as $loss)<p>{{ ['storage'=>'Almacenamiento','display'=>'Exhibición','preparation'=>'Preparación','other'=>'Otra etapa','pending'=>'Etapa pendiente'][$loss->stage] }} · {{ $loss->quantity }} {{ $loss->unit }} · USD {{ \App\Services\Operacion\Dinero::decimal($loss->cost) }}</p>
@empty<p>Sin pérdidas clasificadas. Registra el periodo y la etapa antes de estimar ahorros.</p>@endforelse
</div></div></section>
@endsection

