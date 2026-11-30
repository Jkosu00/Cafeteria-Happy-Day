@extends('layouts.app')
@section('title','Comprobante de mostrador')
@section('content')
@php($money=\App\Services\Operacion\Dinero::decimal(...))
<header class="page-head"><div><h1>Venta #{{ $sale->id }}</h1><p>{{ $sale->business_on }} · {{ $sale->takeaway ? 'Para llevar' : 'Mostrador' }} · {{ $sale->payment_state==='credit' ? 'Saldo a crédito' : 'Cobro registrado' }}</p></div>
<div class="actions">@can('posSell',$case)<a class="btn btn-primary" href="{{ route('pos.index',$case) }}">Volver a cobrar</a>@endcan
<a class="btn btn-secondary" href="{{ route('pos.pdf',[$case,$sale->id]) }}">Descargar PDF</a>
<a class="btn btn-secondary" href="{{ route('pos.pdf',[$case,$sale->id,'thermal'=>1]) }}">PDF térmico</a></div></header>
<div class="grid-2">
<section class="panel"><h2>Comprobante de mostrador</h2><p class="meta">{{ $sale->reference }}</p>
<p class="notice notice-info">{{ $legend }}</p>
<div class="table-wrap"><table><thead><tr><th scope="col">Producto</th><th scope="col">Cantidad</th><th class="num" scope="col">USD</th></tr></thead><tbody>
@foreach($lines as $line) @php($detail=json_decode($line->snapshot,true))
<tr><th scope="row">{{ $detail['name'] }} @if($line->discount)<small class="discount-note">Descuento USD {{ $money($line->discount) }}</small>@endif</th><td>{{ rtrim(rtrim($line->quantity,'0'),'.') }} {{ $detail['unit'] }}</td><td class="num">{{ $money($line->total) }}</td></tr>
@endforeach
</tbody><tfoot><tr><th scope="row">Total</th><td></td><th scope="col" class="num">{{ $money($sale->total) }}</th></tr></tfoot></table></div>
<p>Base USD {{ $money($sale->subtotal) }} · Impuesto del comprobante USD {{ $money($sale->tax) }}</p>
@can('posInspect',$case)
@can('bookRead',$case)<a href="{{ route('entries.show',[$case,$sale->entry_id]) }}">Ver asiento</a>@endcan
@foreach($lines as $line) @php($detail=json_decode($line->snapshot,true))
@foreach($detail['allocations'] as $allocation)<p><a href="{{ route('stock.trace',[$case,$allocation['lot']]) }}">Ver partida #{{ $allocation['lot'] }}</a> · {{ $allocation['inferred'] ? 'Vínculo inferido' : 'Partida identificada' }}</p>@endforeach
@endforeach
@endcan
</section>
<section class="panel"><h2>Cobro</h2>
@foreach($tenders as $tender)<p>{{ $methods[$tender->method] }} · USD {{ $money($tender->applied) }}
@if($tender->method==='cash')<br>Recibido USD {{ $money($tender->received) }} · Vuelto USD {{ $money($tender->change) }}@endif</p>@endforeach
@foreach($returns as $return)<p class="notice notice-info">Devolución #{{ $return->id }} · USD {{ $money($return->amount) }} · {{ $return->reason }}</p>@endforeach
@foreach($refundRequests as $refund)<p>Solicitud #{{ $refund->id }} · {{ ['pending'=>'Pendiente','approved'=>'Aprobada','rejected'=>'Rechazada'][$refund->status] }} @if($refund->decision_note) · {{ $refund->decision_note }} @endif</p>@endforeach
@if(auth()->user()->can('posSell',$case) && $sale->user_id===auth()->id())
<details><summary>Solicitar devolución</summary><form class="form-stack" data-confirm="¿Enviar esta solicitud de devolución?" action="{{ route('pos.refund.request',[$case,$sale->id]) }}" method="post" data-busy>@csrf
<input type="hidden" name="key" value="{{ $key }}">
<label>Producto<select name="line">@foreach($lines as $line)<option value="{{ $line->id }}">{{ json_decode($line->snapshot,true)['name'] }}</option>@endforeach</select></label>
<div class="form-row"><label>Cantidad<input name="quantity" type="number" step=".0001" min=".0001" required></label>
<label>Reembolso<select name="method"><option value="cash">Efectivo</option><option value="card">Tarjeta</option><option value="transfer">Transferencia</option></select></label>
<label>Destino físico<select name="disposition"><option value="money">Solo devolución de dinero</option><option value="stock">Reingreso apto</option><option value="waste">Merma</option></select></label></div>
<label>Motivo<input name="reason" minlength="5" required></label><button class="btn btn-secondary">Enviar a Administración</button>
</form></details>
@endif
</section></div>
@if($documents->isNotEmpty())
<section class="panel"><h2>Historial de comprobantes</h2><p>{{ $legend }}</p>
@forelse($documents as $doc)
@php($state=['accepted'=>'Aceptado','pending'=>'Por procesar','deferred'=>'Demorado','rejected'=>'Rechazado','invalidated'=>'Invalidado'][$doc->status])
<article class="datum">
<h3>{{ $doc->kind==='credit_fiscal' ? 'Comprobante con receptor ficticio' : 'Comprobante de venta' }} · {{ $state }}</h3>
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
