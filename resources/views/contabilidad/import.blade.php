@extends('layouts.app')
@section('title','Importación')
@section('content')
<div class="breadcrumb"><a href="{{ route('periods.show',[$case,$period]) }}">Diario de {{ $period->label() }}</a><x-icon name="chevron-right" /> Importar</div>
<header class="page-head"><div><p class="eyebrow">CAPTURA MASIVA</p><h1>Importar registros</h1><p>Revisa filas y conflictos antes de incorporar movimientos y asientos al periodo.</p></div></header>
@include('contabilidad.period-nav')
<div class="grid-2">
<section class="panel"><h2>Vista previa del archivo</h2><p class="muted">Carga el libro XLSX con los encabezados originales en la fila 4 o un CSV UTF-8 con encabezado en la primera fila. Las fórmulas se omiten.</p>
@if($period->status==='open')
<form method="post" action="{{ route('imports.preview',[$case,$period]) }}" enctype="multipart/form-data" class="form-stack form-section" data-busy>@csrf
<label>Archivo contable<input type="file" name="file" accept=".xlsx,.csv,.txt" required></label>
<label>Tipo de hoja para CSV<select name="sheet">@foreach(['Movimientos','Diario','Balanza','Evidencias'] as $name)<option @selected(old('sheet')===$name)>{{ $name }}</option>@endforeach</select></label>
@include('evidence.select',['field'=>'evidence_id','fieldLabel'=>'Respaldo común (opcional)','selected'=>old('evidence_id')])
<button class="btn btn-primary"><x-icon name="file-up" /> Revisar archivo</button></form>
@endif
<details><summary>Formato de las plantillas CSV</summary>
<p>Movimientos<br><code>ID movimiento,Fecha,Concepto,Importe USD,Pago o pendiente,Tipo de dato,Evidencia 1,Evidencia 2,Nota</code></p>
<p>Diario<br><code>ID asiento,Fecha,Código cuenta,Concepto,Debe USD,Haber USD,ID movimiento,Evidencia</code></p>
<p>Balanza<br><code>Código cuenta,Cuenta,Apertura debe,Apertura haber</code></p>
<p>Evidencias<br><code>ID dato,Dato,Fuente actual,Naturaleza,Soporte por reunir 1,Soporte por reunir 2,Estado,ID y fecha del soporte recibido</code></p>
</details>
</section>
<section class="panel"><h2>Importaciones recientes</h2>
@forelse($recent as $item)<p><a href="{{ route('imports.index',[$case,$period,'lote'=>$item->id]) }}">{{ $item->name }} · #{{ $item->id }}</a> · {{ ['invalid'=>'Con errores','preview'=>'Vista previa','confirmed'=>'Confirmada'][$item->state] }}</p>@empty<p class="empty">Aún no hay importaciones.</p>@endforelse
</section></div>
@if($selected)
@php $preview=$selected->payload['preview']; @endphp
<section class="panel"><h2>{{ $selected->name }}</h2>
<div class="totals"><span>Movimientos <strong>{{ count($preview['movements']) }}</strong></span><span>Asientos <strong>{{ count($preview['entries']) }}</strong></span><span>Coincidencias <strong>{{ $preview['matches'] }}</strong></span><span>Respaldos por reunir <strong>{{ count($preview['pending']) }}</strong></span></div>
@if($preview['errors'])
<div class="notice notice-error" role="alert"><x-icon name="circle-alert" /><div><strong>Corrige el archivo para confirmar</strong><ul>@foreach($preview['errors'] as $error)<li>{{ $error }}</li>@endforeach</ul></div></div>
@elseif(!$preview['movements'] && !$preview['entries'] && !$preview['pending'] && !$preview['matches'])
<p class="empty">El archivo no contiene movimientos, asientos ni datos pendientes para importar.</p>
@endif
@if($preview['movements'])
<div class="table-wrap"><table><thead><tr><th scope="col">Referencia</th><th scope="col">Concepto</th><th class="num" scope="col">Importe USD</th><th scope="col">Respaldo</th></tr></thead><tbody>
@foreach(array_slice($preview['movements'],0,30) as $row)<tr><th scope="row">{{ $row['reference'] }}</th><td>{{ $row['description'] }}</td><td class="num">{{ $row['amount'] }}</td><td>{{ $row['evidence_id'] ? 'Anexo '.$row['evidence_id'] : 'Pendiente' }}@if($row['pending_text']) · Por reunir {{ implode(', ',$row['pending_text']) }}@endif</td></tr>@endforeach
</tbody></table></div>
@endif
@if($selected->state==='preview' && !$preview['errors'] && $period->status==='open' && ($preview['movements'] || $preview['pending'] || $preview['entries']))
<form method="post" action="{{ route('imports.confirm',[$case,$period,$selected]) }}" class="form-section" data-busy>@csrf<button class="btn btn-primary">Confirmar importación</button></form>
@endif
</section>
@endif
@endsection

