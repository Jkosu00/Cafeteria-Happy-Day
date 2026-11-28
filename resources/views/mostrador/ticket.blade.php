@extends('layouts.app')
@section('title','Comprobante de mostrador')
@section('content')
@php($money=\App\Services\Operacion\Dinero::decimal(...))
<header class="page-head"><div><h1>Venta #{{ $sale->id }}</h1><p>{{ $sale->business_on }} · {{ $sale->takeaway ? 'Para llevar' : 'Mostrador' }} · {{ $sale->payment_state==='credit' ? 'Saldo a crédito' : 'Cobro registrado' }}</p></div>
<div class="actions">@can('posSell',$case)<a class="btn btn-primary" href="{{ route('pos.index',$case) }}">Volver a cobrar</a>@endcan
<a class="btn btn-secondary" href="{{ route('pos.pdf',[$case,$sale->id]) }}">Descargar PDF</a>
<a class="btn btn-secondary" href="{{ route('pos.pdf',[$case,$sale->id,'thermal'=>1]) }}">PDF térmico</a></div></header>
<div class="grid-2">
<section class="panel"><h2>Comprobante {{ $case->scope==='demo' ? 'de práctica' : 'interno' }}</h2><p class="meta">{{ $sale->reference }}</p>
@if($case->scope==='demo')<p class="notice notice-info">{{ $legend }}</p>@endif
<div class="table-wrap"><table><thead><tr><th>Producto</th><th>Cantidad</th><th class="num">USD</th></tr></thead><tbody>
@foreach($lines as $line) @php($detail=json_decode($line->snapshot,true))
<tr><th>{{ $detail['name'] }}</th><td>{{ rtrim(rtrim($line->quantity,'0'),'.') }} {{ $detail['unit'] }}</td><td class="num">{{ $money($line->total) }}</td></tr>
@endforeach
</tbody><tfoot><tr><th>Total</th><td></td><th class="num">{{ $money($sale->total) }}</th></tr></tfoot></table></div>
<p>Base USD {{ $money($sale->subtotal) }} · IVA {{ $case->scope==='demo' ? 'de práctica' : 'registrado' }} USD {{ $money($sale->tax) }}</p>
@can('posInspect',$case)
<a href="{{ route('entries.show',[$case,$sale->entry_id]) }}">Ver asiento</a>
@foreach($lines as $line) @php($detail=json_decode($line->snapshot,true))
@foreach($detail['allocations'] as $allocation)<p><a href="{{ route('stock.trace',[$case,$allocation['lot']]) }}">Ver partida #{{ $allocation['lot'] }}</a> · {{ $allocation['inferred'] ? 'Vínculo inferido' : 'Partida identificada' }}</p>@endforeach
@endforeach
@endcan
</section>
<section class="panel"><h2>Cobro</h2>
@foreach($tenders as $tender)<p>{{ $methods[$tender->method] }} · USD {{ $money($tender->applied) }}
@if($tender->method==='cash')<br>Recibido USD {{ $money($tender->received) }} · Vuelto USD {{ $money($tender->change) }}@endif</p>@endforeach
@foreach($returns as $return)<p>Devolución #{{ $return->id }} · USD {{ $money($return->amount) }} · {{ $return->reason }}</p>@endforeach
@can('posManage',$case)
@if($shift)
<details><summary>Registrar devolución</summary><form class="form-stack" action="{{ route('pos.return',[$case,$sale->id]) }}" method="post" data-busy>@csrf
<input type="hidden" name="shift" value="{{ $shift }}"><input type="hidden" name="key" value="{{ $key }}">
<label>Producto<select name="line">@foreach($lines as $line)<option value="{{ $line->id }}">{{ json_decode($line->snapshot,true)['name'] }}</option>@endforeach</select></label>
<div class="form-row"><label>Cantidad<input name="quantity" type="number" step=".0001" min=".0001" required></label>
<label>Reembolso<select name="method"><option value="cash">Efectivo</option><option value="card">Tarjeta</option><option value="transfer">Transferencia</option></select></label>
<label>Destino físico<select name="disposition"><option value="money">Solo devolución de dinero</option><option value="stock">Reingreso apto</option><option value="waste">Merma</option></select></label></div>
<label>Motivo<input name="reason" minlength="5" required></label><button class="btn btn-secondary">Confirmar devolución</button>
</form></details>
@endif
@endcan
</section></div>
@if($case->scope==='demo')
<section class="panel"><h2>Historial académico</h2><p>{{ $legend }}</p>
@forelse($documents as $doc)
@php($state=['accepted'=>'Aceptado','pending'=>'Por procesar','deferred'=>'Demorado','rejected'=>'Rechazado','invalidated'=>'Invalidado'][$doc->status])
<article class="datum">
<h3>{{ $doc->kind==='credit_fiscal' ? 'Crédito fiscal de práctica' : 'Factura de práctica' }} · {{ $state }}</h3>
<p>{{ $doc->identifier }} @if($doc->original_id) · Corrige comprobante #{{ $doc->original_id }} @endif</p>
<p><a href="{{ route('pos.json',[$case,$sale->id,$doc->id]) }}">Descargar datos académicos</a></p>
@foreach($events->get($doc->id,[]) as $event)<p class="meta">{{ $event->created_at }} · {{ $event->reason }}</p>@endforeach
@can('posSimulate',$case)
@if(in_array($doc->status,['pending','deferred','rejected','accepted']))
<form class="form-row" method="post" action="{{ route('pos.correct',[$case,$doc->id]) }}" data-busy>@csrf
<input type="hidden" name="action" value="{{ match($doc->status){'rejected'=>'correct','accepted'=>'invalidate',default=>'resume'} }}">
<label>Motivo<input name="reason" minlength="5" maxlength="500" required></label>
@if($doc->status==='rejected' && $doc->kind==='credit_fiscal')<label>Nombre ficticio corregido<input name="receiver" maxlength="140"></label>@endif
<button class="btn btn-secondary">{{ match($doc->status){'rejected'=>'Guardar corrección','accepted'=>'Invalidar simulación',default=>'Procesar comprobante'} }}</button>
</form>
@endif
@endcan
</article>
@empty<p>El comprobante está por procesar.</p>
@endforelse
</section>
@endif
@endsection
