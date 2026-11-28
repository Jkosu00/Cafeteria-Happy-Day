@extends('layouts.app')
@section('title',\App\Models\DailyOperation::labels()[$kind])
@section('content')
@php
$verbs=['sale'=>'Registrar venta','purchase'=>'Registrar compra','expense'=>'Registrar gasto','collect'=>'Registrar cobro','pay'=>'Pagar factura','loan'=>'Registrar préstamo'];
$defaultDescription=$copy?->movement?->description ?? '';
@endphp
<div class="breadcrumb"><a href="{{ route('cases.show',$case) }}">Hoy</a><x-icon name="chevron-right" /> Registro diario</div>
<header class="page-head"><div><h1>{{ $verbs[$kind] }}</h1><p>{{ $collection ? 'Elige el documento y registra la parte que se liquidó.' : 'Introduce los datos del comprobante. La app prepara el asiento.' }}</p></div><a class="btn btn-secondary" href="{{ route('periods.index',$case) }}">Contabilidad</a></header>
<nav class="actions action-line" aria-label="Tipos de operaciones">
@foreach($verbs as $value=>$verb)
<a class="btn {{ $kind===$value ? 'btn-primary' : 'btn-secondary' }}" href="{{ route('daily.form',[$case,'tipo'=>$value]) }}" @if($kind===$value) aria-current="page" @endif>{{ $verb }}</a>
@endforeach
</nav>
@if(!$open)
<div class="notice notice-info"><x-icon name="info" /><span>Abre el mes de la operación en <a href="{{ route('periods.index',$case) }}">Contabilidad</a>. La fecha debe corresponder a ese mes.</span></div>
@endif
<div class="hd-record-grid">
<section class="panel">
@if($collection && $documents->isEmpty())
<div class="empty"><h2>Sin documentos pendientes</h2><p>Los documentos a crédito aparecen aquí al confirmar su registro.</p><p><a href="{{ route('daily.balances',$case) }}">Consultar cuentas por cobrar y pagar</a></p></div>
@else
<form method="post" enctype="multipart/form-data" action="{{ route('daily.store',$case) }}" class="form-stack" data-daily-form data-busy>
@csrf
<input type="hidden" name="kind" value="{{ $kind }}"><input type="hidden" name="submission_key" value="{{ old('submission_key',$key) }}">
@if($collection)
<label>Factura o documento<select name="original_id" required><option value="">Selecciona un documento</option>
@foreach($documents as $document)
<option value="{{ $document->id }}" @selected(old('original_id',$selected?->id)==$document->id)>{{ $document->party }} · {{ $document->movement->description }} · saldo USD {{ $document->balance() }}</option>
@endforeach</select></label>
@else
<label>{{ in_array($kind,['purchase','expense'],true) ? 'Proveedor' : ($kind==='loan' ? 'Entidad que otorga el préstamo' : 'Cliente o punto de venta') }}
<input name="party" required maxlength="160" value="{{ old('party',$copy?->party) }}" autocomplete="off"></label>
@endif
<label>Concepto<input name="description" required maxlength="500" value="{{ old('description',$defaultDescription) }}" placeholder="{{ $kind==='purchase' ? 'Ej. Compra de insumos para cocina' : 'Describe el movimiento' }}"></label>
<div class="form-row"><label>Fecha<input name="date" type="date" required value="{{ old('date',today()->toDateString()) }}"></label>
<label>Importe USD<input type="number" name="amount" required min=".01" step=".01" value="{{ old('amount',$copy?->amount) }}" placeholder="0.00"></label>
<label>Forma de pago<select name="payment_mode" data-payment-mode>
@foreach(['cash'=>'Efectivo','bank'=>'Banco o transferencia','credit'=>'A crédito'] as $mode=>$label)
@continue($mode==='credit' && ($collection || $kind==='loan'))
<option value="{{ $mode }}" @selected(old('payment_mode',$copy?->payment_mode)===$mode)>{{ $label }}</option>
@endforeach</select></label></div>
@if(!$collection && $kind!=='loan')
<label data-credit-date>Fecha de vencimiento si queda a crédito<input type="date" name="due_on" value="{{ old('due_on') }}"></label>
@endif
<details @if($errors->has('file') || $errors->has('evidence_id')) open @endif><summary>Adjuntar comprobante</summary><div class="form-row">
<label>Archivo nuevo<input name="file" type="file" accept=".pdf,.jpg,.jpeg,.png,.txt,.csv,.xlsx"></label>
@include('evidence.select',['field'=>'evidence_id','selected'=>old('evidence_id')])
</div><p class="meta">{{ $case->scope==='real' ? 'El expediente requiere un comprobante antes de confirmar la operación.' : 'Puedes usar un archivo de prueba para practicar.' }}</p></details>
<button class="btn btn-primary"><x-icon name="circle-check" /> Revisar registro</button>
</form>
@endif
</section>
<aside class="panel hd-hint-panel"><span class="feature-icon"><x-icon :name="$collection ? 'scale' : 'book-open'" /></span>
<h2>{{ $collection ? 'El saldo se actualiza al confirmar' : 'Del comprobante al libro' }}</h2>
<p>{{ $collection ? 'Una factura puede tener varios pagos. Cada pago se vincula al original y descuenta solo el importe confirmado.' : 'Primero revisas el registro. Al confirmarlo, quedan disponibles el asiento, el respaldo y el efecto en las cuentas.' }}</p>
<a href="{{ route('daily.balances',$case) }}">Ver cuentas por cobrar y pagar</a>
</aside></div>
@endsection

