<!doctype html>
<html lang="es"><meta charset="utf-8"><style>
body{font-family:DejaVu Sans,sans-serif;font-size:10px;color:#122a20;margin:12px}
h1{font-size:18px} h2{font-size:13px} table{width:100%;border-collapse:collapse} th,td{padding:5px;border-bottom:1px solid #dedede;text-align:left}.num{text-align:right}.notice{border:1px solid #555;padding:7px;font-weight:bold}
</style><body>
@php($money=\App\Services\Operacion\Dinero::decimal(...))
<h1>{{ $case->company }}</h1>
<h2>{{ $case->scope==='demo' ? 'Comprobante de práctica' : 'Comprobante interno de mostrador' }} #{{ $sale->id }}</h2>
@if($case->scope==='demo')<p class="notice">{{ $legend }}</p>@endif
<p>{{ $sale->business_on }}<br>{{ $sale->reference }}</p>
@if($doc=$documents->first())
<p>{{ $doc->identifier }} · {{ match($doc->status){'accepted'=>'Aceptado','deferred'=>'Demorado','rejected'=>'Rechazado','invalidated'=>'Invalidado',default=>'Pendiente'} }}<br>{{ $doc->kind==='credit_fiscal' ? 'Crédito fiscal de práctica' : 'Factura de práctica' }}</p>
@php($receiver=json_decode($doc->payload,true)['receiver'])
@if($receiver)<p>Receptor ficticio · {{ $receiver['name'] }} · {{ $receiver['registration'] }}<br>{{ $receiver['activity'] }} · {{ $receiver['address'] }}</p>@endif
@endif
<table><thead><tr><th>Producto</th><th>Cant.</th><th class="num">USD</th></tr></thead><tbody>
@foreach($lines as $line)<tr><th>{{ json_decode($line->snapshot,true)['name'] }}</th><td>{{ rtrim(rtrim($line->quantity,'0'),'.') }}</td><td class="num">{{ $money($line->total) }}</td></tr>@endforeach
</tbody><tfoot><tr><th>Total</th><td></td><th class="num">{{ $money($sale->total) }}</th></tr></tfoot></table>
<p>Base USD {{ $money($sale->subtotal) }} · IVA USD {{ $money($sale->tax) }}</p>
@foreach($tenders as $payment)<p>{{ $methods[$payment->method] }} · USD {{ $money($payment->applied) }} @if($payment->method==='cash') · Vuelto USD {{ $money($payment->change) }} @endif</p>@endforeach
@foreach($returns as $return)<p>Devolución relacionada #{{ $return->id }} · USD {{ $money($return->amount) }}</p>@endforeach
</body></html>
