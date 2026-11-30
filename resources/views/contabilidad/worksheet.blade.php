@extends('layouts.app')
@section('title','Hoja y estados')
@section('content')
<div class="breadcrumb"><a href="{{ route('periods.index',$case) }}">Periodos contables</a><x-icon name="chevron-right" /> {{ ucfirst($period->label()) }}</div>
<header class="page-head"><div><p class="eyebrow">CIERRE CONTABLE</p><h1>Hoja de trabajo y estados</h1><p>{{ ucfirst($period->label()) }} · USD</p></div><x-status :value="$period->status" /></header>
@include('contabilidad.period-nav')
<nav class="actions sheet-nav" aria-label="Secciones de los estados financieros"><a href="#hoja">Hoja de trabajo</a><a href="#estados">Estados financieros</a><a href="#conciliaciones">Conciliaciones</a></nav>
<section class="panel" id="hoja"><h2>Hoja de trabajo</h2>
@if(!$period->entries()->where('status','published')->exists())<p class="empty">Pendiente de publicar saldos y movimientos.</p>@endif
<div class="table-wrap" role="region" tabindex="0" aria-label="Hoja de trabajo, importes en USD"><table class="sticky-first"><thead><tr><th rowspan="2" scope="col">Cuenta</th>@foreach(['Sin ajustar','Ajustes','Ajustada','Resultados','Situación'] as $head)<th colspan="2" scope="col">{{ $head }}</th>@endforeach</tr><tr>@for($i=0;$i<5;$i++)<th class="num" scope="col">Debe</th><th class="num" scope="col">Haber</th>@endfor</tr></thead><tbody>
@foreach($sheet['statement']['rows'] as $row)
<tr><th scope="row">@if($row['account_id'])<a href="{{ route('periods.ledger',[$case,$period,'account'=>$row['account_id']]) }}">{{ $row['label'] }}</a>@else{{ $row['label'] }}@endif</th>
@foreach($row['values'] as $value)<td class="num">{{ (float)$value ? number_format((float)$value,2) : '—' }}</td>@endforeach</tr>
@endforeach
</tbody><tfoot><tr><th scope="row">Total USD</th>@foreach($sheet['statement']['totals'] as $value)<th scope="col" class="num">{{ number_format($value,2) }}</th>@endforeach</tr></tfoot></table></div>
</section>
<div class="grid-2" id="estados">
@foreach($sheet['reports'] as $title=>$values)
<section class="panel statement" id="estado-{{ \Illuminate\Support\Str::slug($title) }}"><h2>{{ $title }}</h2><table><tbody>@foreach($values as $label=>$value)<tr><th scope="row">{{ $label }}</th><td class="num">USD {{ number_format((float)$value,2) }}</td></tr>@endforeach</tbody></table></section>
@endforeach
</div>
<section class="panel" id="conciliaciones"><h2>Conciliaciones</h2>
@foreach($eligible as $account)
@php $record=$reconciliations->get($account->id); @endphp
<details><summary>{{ $account->name }} · USD {{ $balances[$account->id] }} en libro</summary>
@if($record)<p>Saldo observado USD {{ number_format((float)$record->observed,2) }} · Diferencia USD {{ bcsub((string)$record->observed,$balances[$account->id],2) }}. {{ $record->note }}</p>@else<p class="muted">Saldo observado pendiente.</p>@endif
@can('account',$case)@if($period->status!=='closed')
<form method="post" action="{{ route('periods.reconcile',[$case,$period]) }}" class="form-row form-section" data-busy>@csrf<input type="hidden" name="account_id" value="{{ $account->id }}">
<label>Saldo observado USD<input name="observed" type="number" step=".01" required value="{{ $record?->observed }}"></label>
<label>Respaldo<select name="evidence_id" @required($case->scope==='real')><option value="">Selecciona evidencia</option>@foreach($evidence as $file)<option value="{{ $file->id }}" @selected($record?->evidence_id===$file->id)>{{ $file->title }}</option>@endforeach</select></label>
<label>Observación<input name="note" required maxlength="500" value="{{ $record?->note }}"></label><button class="btn btn-secondary">Guardar conciliación</button>
</form>
@endif @endcan
</details>
@endforeach
</section>
@endsection

