@extends('layouts.app')
@section('title',$entry ? 'Editar borrador' : 'Nueva operación')
@section('content')
<div class="breadcrumb"><a href="{{ route('periods.show',[$case,$period]) }}">Diario</a><x-icon name="chevron-right" /> {{ ucfirst($period->label()) }}</div>
<header class="page-head"><div><p class="eyebrow">CONTABILIDAD</p><h1>{{ $entry ? 'Editar borrador' : 'Nueva operación' }}</h1><p>Documenta el movimiento y prepara sus líneas de partida doble.</p></div></header>
@php
$movement=$entry?->movement ?? ($imported ?? null);
$initial=($entry ?? $copy ?? null)?->lines->toArray() ?? [['account_id'=>'','debit'=>'','credit'=>''],['account_id'=>'','debit'=>'','credit'=>'']];
$today=now()->between($period->starts_on,$period->ends_on->copy()->endOfDay()) ? now()->toDateString() : $period->starts_on->toDateString();
@endphp
@isset($copy)<p class="notice notice-info">Indica una referencia nueva y confirma las fechas y el comprobante antes de guardar la copia.</p>@endisset
<form method="post" action="{{ $entry ? route('entries.update',[$case,$entry]) : route('operations.store',[$case,$period]) }}" enctype="multipart/form-data" data-busy>
@csrf
@isset($imported)<input type="hidden" name="imported_movement" value="{{ $imported->id }}"><p class="notice notice-info">Movimiento importado {{ $imported->reference }} · Debe USD {{ $imported->amount }}</p>@endisset
@if($entry)@method('PATCH')<input type="hidden" name="version" value="{{ $entry->version }}"><input type="hidden" name="evidence_id" value="{{ $movement->evidence_id }}">@endif
<section class="panel form-stack"><h2>Datos de la operación</h2>
<div class="form-row">
<label>Referencia única<input name="reference" maxlength="100" required value="{{ old('reference',$movement?->reference) }}" @readonly(isset($imported)) placeholder="Ej. CIERRE-001"></label>
<label>Fecha contable<input name="posted_on" type="date" min="{{ $period->starts_on->toDateString() }}" max="{{ $period->ends_on->toDateString() }}" required value="{{ old('posted_on',$entry?->posted_on?->toDateString() ?? ($imported ?? null)?->occurred_on?->toDateString() ?? $today) }}"></label>
<label>Fecha de devengo<input name="accrued_on" type="date" value="{{ old('accrued_on',$movement?->accrued_on?->toDateString()) }}"></label>
<label>Fecha de pago<input name="paid_on" type="date" value="{{ old('paid_on',$movement?->paid_on?->toDateString()) }}"></label>
</div>
<div class="form-row">
<label>Tipo de movimiento<select name="type">@foreach(['sale'=>'Venta','purchase'=>'Compra','payroll'=>'Nómina','collect'=>'Cobro','pay'=>'Pago de factura','loan'=>'Préstamo','expense'=>'Gasto','other'=>'Otro'] as $value=>$label)<option value="{{ $value }}" @selected(old('type',$movement?->type ?? ($copy ?? null)?->movement?->type)===$value)>{{ $label }}</option>@endforeach</select></label>
<label>Tipo de asiento<select name="kind">@foreach(collect(\App\Models\Entry::kinds())->except('reversal') as $value=>$label)<option value="{{ $value }}" @selected(old('kind',$entry?->kind ?? ($copy ?? null)?->kind ?? 'regular')===$value)>{{ $label }}</option>@endforeach</select></label>
<label>Concepto<input name="description" value="{{ old('description',$entry?->description ?? ($imported ?? null)?->description ?? ($copy ?? null)?->description) }}" maxlength="500" required placeholder="Ej. Venta de contado"></label>
</div>
@if(!$entry)
<div class="form-row">
<label>Subir evidencia<input type="file" name="file" accept=".pdf,.jpg,.jpeg,.png,.csv,.txt,.xlsx"></label>
<label>O vincular un respaldo registrado<select name="evidence_id"><option value="">Selecciona un archivo</option>@foreach($evidence as $file)<option value="{{ $file->id }}" @selected(old('evidence_id',($imported ?? null)?->evidence_id)==$file->id)>{{ $file->title }}</option>@endforeach</select></label>
</div>
<p class="field-hint">Adjunta PDF, imagen, TXT, CSV o XLSX de hasta 10 MB. El archivo se guarda en el expediente privado.</p>
@endif
</section>
<section class="panel"><h2>Líneas del asiento</h2><p class="muted action-line">Ingresa un importe positivo en un solo lado por línea.</p>
<div class="entry-lines" data-line-editor>
@foreach(array_values(old('lines',$initial)) as $index=>$line) @include('contabilidad.line-fields') @endforeach
</div>
<template id="line-template">@include('contabilidad.line-fields',['index'=>'INDEX','line'=>[]])</template>
<button class="btn btn-secondary form-section" type="button" data-add-line><x-icon name="plus" /> Añadir línea</button>
<div class="totals" aria-live="polite"><span>Debe USD <strong data-total="debit">0.00</strong></span><span>Haber USD <strong data-total="credit">0.00</strong></span><span>Diferencia USD <strong data-total="difference">0.00</strong></span></div>
<div class="actions"><button class="btn btn-primary"><x-icon name="save" /> Guardar borrador</button><a class="btn btn-secondary" href="{{ route('periods.show',[$case,$period]) }}">Volver al diario</a></div>
</section>
</form>
@endsection

