@extends('layouts.app')
@section('title','Cuenta T')
@section('content')
<div class="breadcrumb"><a href="{{ route('periods.index',$case) }}">Periodos contables</a><x-icon name="chevron-right" /> {{ ucfirst($period->label()) }}</div>
<header class="page-head"><div><p class="eyebrow">MAYOR CONTABLE</p><h1>Cuenta T</h1><p>{{ ucfirst($period->label()) }} · {{ $account->label() }}</p></div><x-status :value="$period->status" /></header>
@include('contabilidad.period-nav')
<section class="panel"><form class="form-row no-print" method="get"><label>Seleccionar cuenta<select name="account" required>@foreach($accounts as $option)<option value="{{ $option->id }}" @selected($option->id===$account->id)>{{ $option->label() }}</option>@endforeach</select></label><button class="btn btn-secondary">Consultar cuenta</button></form></section>
<section class="panel"><h2>{{ $account->name }}</h2>
<div class="table-pair">
@foreach(['debit'=>'Debe','credit'=>'Haber'] as $side=>$label)
<div><h3>{{ $label }} <span>USD</span></h3><div class="table-wrap"><table><tbody>
@foreach($ledger['rows']->filter(fn($row)=>(float)$row['line']->{$side}>0) as $row)
<tr><td><a href="{{ route('entries.show',[$case,$row['line']->entry]) }}">{{ $row['line']->entry->description }}</a></td><td class="num">{{ number_format((float)$row['line']->{$side},2) }}</td></tr>
@endforeach
</tbody><tfoot><tr><th scope="row">Total</th><th scope="col" class="num">{{ number_format((float)$ledger[$side],2) }}</th></tr></tfoot></table></div></div>
@endforeach
</div>
<div class="totals"><span>Saldo anterior USD <strong>{{ number_format((float)$ledger['opening'],2) }}</strong></span><span>Saldo final USD <strong>{{ number_format((float)$ledger['balance'],2) }}</strong></span>
@if((float)$ledger['balance'])<span>{{ (float)$ledger['balance']>0 ? 'Deudor' : 'Acreedor' }}</span>@endif</div>
@if($ledger['rows']->isEmpty())<p class="empty">{{ $case->scope==='real' && $period->status!=='closed' && !$period->entries()->where('status','published')->exists() ? 'Pendiente de registrar los saldos y movimientos del periodo.' : 'Sin movimientos publicados en esta cuenta.' }}</p>@endif
</section>
@if($ledger['rows']->isNotEmpty())
<section class="panel"><h2>Movimientos y contrapartidas</h2><div class="table-wrap"><table><thead><tr><th scope="col">Fecha</th><th scope="col">Asiento</th><th scope="col">Contrapartida</th><th class="num" scope="col">Saldo acumulado USD</th></tr></thead><tbody>
@foreach($ledger['rows'] as $row)
@php $line=$row['line']; @endphp
<tr><td>{{ $line->entry->posted_on->format('d/m/Y') }}</td><th scope="col"><a href="{{ route('entries.show',[$case,$line->entry]) }}">#{{ $line->entry->number }} · {{ $line->entry->description }}</a></th><td>{{ $line->entry->lines->where('account_id','!=',$account->id)->map(fn($item)=>$item->account->name)->unique()->implode(', ') }}</td><td class="num">{{ number_format((float)$row['balance'],2) }}</td></tr>
@endforeach
</tbody></table></div></section>
@endif
@endsection

