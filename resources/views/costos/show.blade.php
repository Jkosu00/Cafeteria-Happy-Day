@extends('layouts.app')
@section('title',$batch->code)
@section('content')
<div class="breadcrumb"><a href="{{ route('costs.index',$case) }}">Costos por lote</a><x-icon name="chevron-right" /> {{ $batch->code }}</div>
<header class="page-head"><div><p class="eyebrow">FICHA DE PRODUCCIÓN</p><h1>Lote {{ $batch->code }}</h1><p>{{ $batch->recipe->name }} · V{{ $batch->recipe->version }} · {{ $batch->made_on->format('d/m/Y') }}</p></div><x-status :value="$batch->period->status" /></header>
@php $money=fn($v)=>$v===null ? 'Pendiente' : 'USD '.number_format((float)$v,2); @endphp
<div class="metric-grid">
<div class="metric"><span class="metric-icon green"><x-icon name="cooking-pot" /></span><div><p>Costo por porción</p><strong>{{ $money($stats['unit']) }}</strong><small>{{ $batch->portions }} porciones aptas</small></div></div>
<div class="metric"><span class="metric-icon peach"><x-icon name="scale" /></span><div><p>Costo de porciones terminadas</p><strong>{{ $money($stats['portionsTotal']) }}</strong><small>{{ $batch->processed_kg+0 }} kg procesados</small></div></div>
<div class="metric"><span class="metric-icon sage"><x-icon name="list-checks" /></span><div><p>Cobertura de controles</p><strong>{{ $stats['coverage']===null ? 'Sin base' : number_format(100*$stats['coverage'],0).' %' }}</strong><small>{{ $stats['lossRate']===null ? 'Tasa de merma sin base' : 'Merma '.number_format(100*$stats['lossRate'],2).' %' }}</small></div></div>
</div>
<section class="panel"><h2>Composición del costo</h2>
@if($batch->evidence)<p class="meta">Base del lote · <a href="{{ route('evidence.download',[$case,$batch->evidence]) }}">Anexo {{ $batch->evidence->id }}</a></p>@endif
@if($batch->note)<p class="muted">{{ $batch->note }}</p>@endif
<div class="table-wrap"><table><thead><tr><th scope="col">Rubro</th><th scope="col">Consumo</th><th class="num" scope="col">Costo unitario USD</th><th class="num" scope="col">Total USD</th><th scope="col">Soporte</th></tr></thead><tbody>
@forelse($batch->lines as $line)
<tr><th scope="row">{{ $line->concept }}<br><small class="muted">{{ \App\Models\BatchLine::categories()[$line->category] }} · {{ $line->fixed ? 'Fijo' : 'Variable' }} · {{ $line->avoidable ? 'Evitable' : 'No evitable' }}</small></th><td>{{ $line->quantity+0 }} {{ $line->unit }}</td><td class="num">{{ number_format((float)$line->unit_cost,4) }}</td><td class="num">{{ number_format($line->quantity*$line->unit_cost,2) }}</td><td>@if($line->evidence)<a href="{{ route('evidence.download',[$case,$line->evidence]) }}">Anexo {{ $line->evidence->id }}</a>@else — @endif</td></tr>
@empty<tr><td colspan="5">Agrega los consumos para calcular el costo.</td></tr>@endforelse
</tbody></table></div>
<div class="totals"><span>Sin empaque <strong>{{ $money($stats['withoutPackage']) }}</strong></span><span>Para llevar <strong>{{ $stats['packageUnits'] ? $money($stats['withPackage']) : 'Sin empaques' }}</strong></span><span>En proceso <strong>{{ $money($stats['wip']) }}</strong></span><span>Pérdida anormal <strong>{{ $money($stats['abnormalCost']) }}</strong></span></div>
<details><summary>Comparar con el estándar y revisar el CIF</summary>
<p>Costo estándar de receta {{ $money($batch->recipe->standard_portion) }}. @if($stats['standardComplete']) Variación de precio {{ $money($stats['priceVariance']) }} y de cantidad {{ $money($stats['quantityVariance']) }}.@else Completa cantidad y precio estándar por línea para calcular las variaciones.@endif</p>
<p>CIF aplicado {{ $money($stats['totals']['cif']) }} · Diferencia de CIF {{ $money($stats['cifVariance']) }}. Calcula la tasa de aplicación como presupuesto de fabricación dividido entre horas de capacidad normal y registra las horas del lote.</p>
</details>
@can('account',$case) @if($batch->period->status==='open')
<details @if(old('concept')) open @endif><summary>Añadir consumo o costo</summary>
<form method="post" action="{{ route('costs.line',[$case,$batch]) }}" class="form-stack" data-busy>@csrf
<div class="form-row"><label>Rubro<select name="category">@foreach(\App\Models\BatchLine::categories() as $key=>$label)<option value="{{ $key }}" @selected(old('category')===$key)>{{ $label }}</option>@endforeach</select></label><label>Concepto<input name="concept" required maxlength="120" value="{{ old('concept') }}"></label><label>Unidad<select name="unit">@foreach(['kg','g','h','u','l','kWh','usd'] as $unit)<option @selected(old('unit')===$unit)>{{ $unit }}</option>@endforeach</select></label></div>
<div class="form-row">@foreach(['quantity'=>'Cantidad real','unit_cost'=>'Costo unitario USD','standard_quantity'=>'Cantidad estándar','standard_price'=>'Precio estándar USD'] as $key=>$label)<label>{{ $label }}<input name="{{ $key }}" value="{{ old($key) }}" type="number" min="0" step=".000001" @required(in_array($key,['quantity','unit_cost']))></label>@endforeach</div>
<div class="form-row">@include('evidence.select',['field'=>'evidence_id','selected'=>old('evidence_id')])<label class="check"><input type="checkbox" name="avoidable" value="1" @checked(old('avoidable'))> Costo evitable</label><label class="check"><input type="checkbox" name="fixed" value="1" @checked(old('fixed'))> Costo fijo</label></div>
<button class="btn btn-primary">Agregar línea</button></form></details>
@endif @endcan
</section>
<section class="panel"><h2>Bitácora y pérdidas</h2><p class="muted">La merma vinculada al almacenamiento puede respaldar el ahorro incremental de la capacidad dedicada.</p>
<div class="totals"><span>Descarte <strong>{{ $stats['lossKg'] }} kg</strong></span><span>Atribuible a almacenamiento <strong>{{ $stats['storageKg'] }} kg</strong></span><span>Costo evitable atribuible <strong>{{ $money($stats['storageCost']) }}</strong></span></div>
<div class="table-wrap"><table><thead><tr><th scope="col">Etapa</th><th class="num" scope="col">Programados</th><th class="num" scope="col">Realizados</th><th class="num" scope="col">Cobertura</th></tr></thead><tbody>
@foreach($stats['coverageByStage'] as $key=>$row)<tr><th scope="row">{{ \App\Models\Batch::stages()[$key] }}</th><td class="num">{{ $row['planned'] }}</td><td class="num">{{ $row['performed'] }}</td><td class="num">{{ $row['planned'] ? number_format($row['covered']/$row['planned']*100,0).' %' : 'Sin base' }}</td></tr>@endforeach
</tbody></table></div>
@php $eventTypes=['reading'=>'Lectura','deviation'=>'Desviación','loss'=>'Descarte','no_incident'=>'Turno sin incidente']; @endphp
<details><summary>Consultar eventos y correcciones</summary><div class="table-wrap"><table><thead><tr><th scope="col">Referencia y fecha</th><th scope="col">Etapa</th><th scope="col">Registro</th><th scope="col">Responsable</th></tr></thead><tbody>
@forelse($batch->events as $event)
<tr><th scope="row">{{ $event->event_key }}<br><small>{{ $event->observed_at->format('d/m/Y H:i') }}</small></th><td>{{ \App\Models\Batch::stages()[$event->stage] }}</td><td>{{ $eventTypes[$event->kind] }} · {{ $event->value }} {{ $event->unit }} {{ $event->instrument }}
@if($event->loss) · {{ $event->loss->kg+0 }} kg: {{ $event->loss->cause }} @endif
@if($event->note)<br>{{ $event->note }}@endif
@if(!$stats['events']->contains('id',$event->id))<br><x-status value="Sustituido" />@endif
@if($event->evidence) · <a href="{{ route('evidence.download',[$case,$event->evidence]) }}">Anexo {{ $event->evidence->id }}</a>@endif</td><td>{{ $event->responsible }}</td></tr>
@empty<tr><td colspan="4">Sin eventos. Aún no hay base para medir merma.</td></tr>@endforelse
</tbody></table></div></details>
@can('account',$case) @if($batch->period->status==='open')
<details @if(old('event_key')) open @endif><summary>Registrar lectura, incidencia o corrección</summary><form method="post" action="{{ route('costs.event',[$case,$batch]) }}" class="form-stack" data-busy>@csrf
<div class="form-row"><label>ID del evento<input name="event_key" required value="{{ old('event_key',$batch->code.'-'.str()->random(8)) }}"></label><label>Fecha y hora de El Salvador<input type="datetime-local" name="observed_at" required value="{{ old('observed_at',$batch->made_on->toDateString().'T'.now()->format('H:i')) }}"></label><label>Responsable (código)<input name="responsible" required value="{{ old('responsible') }}"></label></div>
<div class="form-row"><label>Etapa<select name="stage">@foreach(\App\Models\Batch::stages() as $key=>$label)<option value="{{ $key }}" @selected(old('stage')===$key)>{{ $label }}</option>@endforeach</select></label><label>Tipo de evento<select name="kind">@foreach($eventTypes as $key=>$label)<option value="{{ $key }}" @selected(old('kind')===$key)>{{ $label }}</option>@endforeach</select></label><label>Corrige un evento anterior<select name="correction_of"><option value="">Evento nuevo</option>@foreach($stats['events'] as $event)<option value="{{ $event->id }}" @selected(old('correction_of')==$event->id)>{{ $event->event_key }}</option>@endforeach</select></label></div>
<div class="form-row"><label>Lectura<input type="number" name="value" step=".000001" value="{{ old('value') }}"></label><label>Unidad de lectura<select name="unit"><option value="">Selecciona una unidad</option>@foreach(['C'=>'°C','min'=>'min','h'=>'h','kg'=>'kg','u'=>'unidad'] as $key=>$label)<option value="{{ $key }}" @selected(old('unit')===$key)>{{ $label }}</option>@endforeach</select></label><label>Instrumento<input name="instrument" value="{{ old('instrument') }}"></label></div>
<div class="form-row"><label>Descarte kg<input name="kg" type="number" min="0" step=".000001" value="{{ old('kg') }}"></label><label>Causa del descarte<input name="cause" value="{{ old('cause') }}"></label><label>Costo evitable USD/kg<input name="avoidable_cost_kg" type="number" min="0" step=".000001" value="{{ old('avoidable_cost_kg') }}"></label></div>
<div class="actions"><label class="check"><input name="abnormal" value="1" type="checkbox" @checked(old('abnormal'))> Pérdida anormal</label><label class="check"><input name="storage_related" value="1" type="checkbox" @checked(old('storage_related'))> Causa de almacenamiento confirmada</label></div>
@include('evidence.select',['field'=>'evidence_id','selected'=>old('evidence_id')])
<label>Observación o motivo de corrección<textarea name="note">{{ old('note') }}</textarea></label><button class="btn btn-primary">Guardar evento</button></form></details>
<details><summary>Importar plantilla de mediciones</summary><p class="muted">Usa las claves de etapa receive, storage, thaw, cook, hold y serve. Tipos válidos: reading, deviation, loss y no_incident.</p><form method="post" action="{{ route('costs.import',[$case,$batch]) }}" enctype="multipart/form-data" class="form-row form-section" data-busy>@csrf<label>Archivo medicion-lotes.csv<input name="file" type="file" accept=".csv,.txt" required></label><button class="btn btn-secondary">Importar bitácora</button></form></details>
@endif @endcan
</section>
@endsection

