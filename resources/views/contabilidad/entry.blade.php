@extends('layouts.app')
@section('title','Asiento contable')
@section('content')
<div class="breadcrumb"><a href="{{ route('periods.show',[$case,$period]) }}">Diario de {{ $period->label() }}</a><x-icon name="chevron-right" /> Asiento</div>
<header class="page-head"><div><p class="eyebrow">{{ mb_strtoupper(\App\Models\Entry::kinds()[$entry->kind]) }}</p><h1>{{ $entry->description }}</h1><p>{{ $entry->posted_on->format('d/m/Y') }} @if($entry->number) · Asiento {{ str_pad($entry->number,4,'0',STR_PAD_LEFT) }} @endif</p></div><x-status :value="$entry->status" /></header>
@include('contabilidad.daily-context')
@isset($origin)<p class="action-line"><a class="btn btn-secondary" href="{{ route($origin['route'],[$case,$origin['id']]) }}">{{ $origin['label'] }}</a></p>@endisset
<section class="panel">
<h2>Partida doble</h2>
<div class="table-wrap"><table><thead><tr><th scope="col">Cuenta</th><th class="num" scope="col">Debe USD</th><th class="num" scope="col">Haber USD</th></tr></thead><tbody>
@foreach($entry->lines as $line)<tr><th scope="row">@if($entry->status==='published')<a href="{{ route('periods.ledger',[$case,$period,'account'=>$line->account_id]) }}">{{ $line->account->label() }}</a>@else{{ $line->account->label() }}@endif</th>
<td class="num">{{ number_format((float)$line->debit,2) }}</td><td class="num">{{ number_format((float)$line->credit,2) }}</td></tr>@endforeach
</tbody><tfoot><tr><th scope="row">Totales</th><th scope="col" class="num">{{ number_format((float)$totals['debit'],2) }}</th><th scope="col" class="num">{{ number_format((float)$totals['credit'],2) }}</th></tr></tfoot></table></div>
<div class="totals"><strong>Diferencia USD {{ $totals['difference'] }}</strong>
@if(bccomp($totals['difference'],'0',2)!==0)<span class="badge badge-bad"><x-icon name="circle-alert" /> Descuadrado</span>@endif</div>
@if($entry->movement)<p class="meta">Movimiento {{ $entry->movement->reference }} @if($entry->movement->evidence && $files->contains('id', $entry->movement->evidence->id)) · <a href="{{ route('evidence.download',[$case,$entry->movement->evidence]) }}">Descargar evidencia</a>@endif</p>@endif
@if($entry->reverses_id)<p><a href="{{ route('entries.show',[$case,$entry->reverses_id]) }}">Ver asiento original</a></p>@endif
@if($entry->reversal)<p><a href="{{ route('entries.show',[$case,$entry->reversal]) }}">Ver reversión</a></p>@endif
@if($entry->movement && $period->status==='open')
@can('account',$case)
<details><summary>Vincular respaldo al movimiento</summary>
<form method="post" class="form-row" action="{{ route('movements.attach',[$case,$entry->movement]) }}" data-busy>@csrf
@include('evidence.select',['field'=>'evidence_id','required'=>true,'selected'=>null])
<button class="btn btn-secondary">Vincular evidencia</button></form></details>
@endcan
@endif
<div class="actions form-section">
@can('account',$case)
@if($copyPeriod && $entry->kind!=='reversal' && !$entry->movement?->dailyOperation)<a href="{{ route('operations.create',[$case,$copyPeriod,'copia'=>$entry->id]) }}" class="btn btn-secondary">Duplicar como borrador</a>@endif
@endcan
@if($entry->status==='draft' && $period->status==='open')
@can('account',$case)
@if(!$entry->movement?->dailyOperation)<form method="post" data-confirm="¿Publicar este asiento en el mayor?" action="{{ route('entries.publish',[$case,$entry]) }}" data-busy>@csrf<input type="hidden" name="version" value="{{ $entry->version }}"><button class="btn btn-primary" data-busy-label="Publicando…"><x-icon name="circle-check" /> Publicar asiento</button></form>@endif
@if($entry->movement?->evidence_id)<a href="{{ route('entries.edit',[$case,$entry]) }}" class="btn btn-secondary">Editar borrador</a>@endif
@endcan
@endif
@if($entry->status==='published')<a href="{{ route('periods.ledger',[$case,$period,'account'=>$entry->lines->first()->account_id]) }}" class="btn btn-primary"><x-icon name="columns-2" /> Ver en cuenta T</a>@endif
<a href="{{ request('origen')==='saldos' ? route('daily.balances',[$case,...request()->only(['q','tipo','estado','page'])]) : route('periods.show',[$case,$period,...request()->only(['q','account','from','to','page'])]) }}" class="btn btn-secondary">{{ request('origen')==='saldos' ? 'Volver a saldos' : 'Volver al diario' }}</a>
</div>
@can('account',$case)
@if($entry->status==='draft' && in_array($period->status,['open','review']))
<details><summary>Descartar borrador</summary>
<form method="post" action="{{ route('entries.discard',[$case,$entry]) }}">@csrf @method('DELETE')<button class="btn btn-danger">Confirmar descarte</button></form></details>
@elseif($entry->status==='published' && $entry->kind!=='reversal' && !$entry->reversal && $period->status==='open')
<details><summary>Revertir asiento</summary><form method="post" class="form-row" data-confirm="¿Registrar la reversión del asiento publicado?" action="{{ route('entries.reverse',[$case,$entry]) }}" data-busy>@csrf
<label>Motivo<input name="reason" value="{{ old('reason') }}" minlength="5" maxlength="500" required></label><button class="btn btn-danger">Publicar reversión</button></form></details>
@endif
@endcan
</section>
@endsection

