@extends('layouts.app')
@section('title','Documentos')
@section('content')
<header class="page-head"><div><h1>Documentos</h1><p>Busca un comprobante, una fuente de cálculo o un anexo del expediente.</p></div></header>
<div class="hd-doc-grid">
<section class="panel">
<form method="get" class="form-row action-line">
<label>Buscar documento<input type="search" name="q" value="{{ request('q') }}" placeholder="Nombre, origen o folio"></label>
<label>Clase<select name="kind"><option value="">Todas</option>@foreach(\App\Models\Evidence::kinds() as $key=>$label)<option value="{{ $key }}" @selected(request('kind')===$key)>{{ $label }}</option>@endforeach</select></label>
<label>Mes del documento<input type="month" name="month" value="{{ request('month') }}"></label><button class="btn btn-primary">Buscar</button></form>
<div class="group-title"><h2>Archivo</h2><span class="meta">{{ $files->total() }} documentos</span></div>
<div class="table-wrap"><table><thead><tr><th scope="col">Anexo</th><th scope="col">Origen</th><th scope="col">Archivo</th></tr></thead><tbody>
@forelse($files as $file)<tr><th scope="row">#{{ $file->id }} · {{ $file->title }}<br><small>{{ \App\Models\Evidence::kinds()[$file->kind] }}</small></th><td>{{ $file->origin }} · {{ $file->locator }}<br><small>{{ $file->document_date?->format('d/m/Y') ?? 'Fecha pendiente' }}</small></td><td><a href="{{ route('evidence.download',[$case,$file]) }}">Descargar</a>@can('account',$case)<form method="post" action="{{ route('evidence.visibility',[$case,$file]) }}">@csrf @method('PATCH')<input type="hidden" name="share" value="{{ $file->restricted ? 1 : 0 }}"><button class="btn btn-secondary">{{ $file->restricted ? 'Compartir con análisis y revisión' : 'Restringir respaldo' }}</button></form>@endcan</td></tr>
@empty<tr><td colspan="3">Todavía no hay anexos.</td></tr>@endforelse
</tbody></table></div>@include('layouts.pagination',['items'=>$files])</section>
@if(auth()->user()->can('support',$case) || auth()->user()->can('review',$case))
<section class="panel hd-hint-panel"><span class="feature-icon"><x-icon name="folder-open" /></span><h2>Agregar un respaldo</h2><p>Ten a mano el archivo y la referencia para poder encontrarlo después.</p><details @if($errors->any()) open @endif><summary>Adjuntar documento</summary><form method="post" action="{{ route('evidence.store',$case) }}" enctype="multipart/form-data" class="form-stack" data-busy>@csrf
<label>Título<input name="title" value="{{ old('title') }}" required maxlength="180"></label><div class="form-row">
<label>Clase<select name="kind">@foreach(\App\Models\Evidence::kinds() as $key=>$label)@continue($key!=='manual' && !auth()->user()->can('support',$case))<option value="{{ $key }}" @selected(old('kind')===$key)>{{ $label }}</option>@endforeach</select></label><label>Fecha del documento<input name="document_date" type="date" value="{{ old('document_date') }}"></label></div>
<div class="form-row"><label>Origen primario<input name="origin" value="{{ old('origin') }}" required maxlength="180"></label><label>Página, folio o línea<input name="locator" value="{{ old('locator') }}" required maxlength="180"></label></div>
<label>Archivo<input type="file" name="file" required accept=".pdf,.jpg,.jpeg,.png,.xls,.xlsx,.csv,.txt"></label><button class="btn btn-primary"><x-icon name="paperclip" /> Registrar archivo</button></form></details></section>
@endif
</div>
@can('support',$case)
<section class="panel"><h2>Datos que alimentan los cálculos</h2>
@foreach($inputs as $datum)
@php($visibleSources = $datum->evidence->whereIn('id', $sources->modelKeys()))
<details id="dato-{{ $datum->id }}"><summary>{{ $datum->label }} · {{ $datum->value===null ? 'Pendiente' : rtrim(rtrim($datum->value,'0'),'.').' '.$datum->unit }}</summary>
<p>{{ $datum->dependency }}</p><div class="actions form-section"><x-status :value="$datum->supported() ? 'verified' : $datum->nature"/><span class="meta">Versión {{ $datum->version }} · {{ $visibleSources->count() }} respaldos visibles</span></div>
@if($datum->note)<p class="muted">{{ $datum->note }}</p>@endif
@foreach($visibleSources as $source)<p class="meta">Anexo {{ $source->id }} · {{ $source->origin }} · {{ $source->locator }} · <a href="{{ route('evidence.download',[$case,$source]) }}">Archivo</a></p>@endforeach
@can('support',$case)
<form method="post" action="{{ route('inputs.update',[$case,$datum]) }}" class="form-stack form-section" data-busy>@csrf @method('PATCH')<input type="hidden" name="version" value="{{ $datum->version }}">
<div class="form-row"><label>Valor ({{ $datum->unit }})<input type="number" name="value" step="any" value="{{ $datum->value }}"></label>
<label>Naturaleza<select name="nature">@foreach(['pending'=>'Pendiente','estimated'=>'Estimación','documented'=>'Documentado'] as $key=>$label)<option value="{{ $key }}" @selected($datum->nature===$key)>{{ $label }}</option>@endforeach</select></label>
<label>Vigencia<input type="date" name="effective_on" value="{{ $datum->effective_on?->toDateString() }}"></label></div>
<label>Observación<textarea name="note">{{ $datum->note }}</textarea></label>
<label>Respaldos<select name="sources[]" multiple size="3">@foreach($sources as $file)<option value="{{ $file->id }}" @selected($datum->evidence->contains('id',$file->id))>#{{ $file->id }} · {{ $file->title }}</option>@endforeach</select></label>
<button class="btn btn-secondary">Guardar dato</button></form>
@endcan
</details>
@endforeach
</section>
@endcan
@endsection

