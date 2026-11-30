@extends('layouts.app')
@section('title','Trazabilidad de partida')
@section('content')
<header class="page-head"><div><h1>{{ $item->name }} · partida #{{ $record->id }}</h1><p>{{ $locations[$record->location_id] }} · Recibida {{ $record->received_on }} · Vence {{ $record->expires_on ?? 'por confirmar' }}</p></div>
<a class="btn btn-secondary" href="{{ route('stock.index',$case) }}">Volver a inventario</a></header>
<div class="grid-2"><section class="panel"><h2>Origen y destino</h2>
<p>Saldo actual {{ $record->quantity }} {{ $item->unit }} · {{ \App\Services\Operacion\Kardex::LOT_STATES[$record->lot_status] }}@if($record->lot_status !== 'consignment' && $record->ownership === 'consignment') · En consignación @endif.</p>
@if($record->external_lot)<p>Etiqueta del proveedor {{ $record->external_lot }}.</p>@endif
@if($receipt)<p><a href="{{ route('stock.order',[$case,$receipt->order_id]) }}">Ver pedido y recepción #{{ $receipt->id }}</a></p>@endif
@if($record->origin_id)<p><a href="{{ route('stock.trace',[$case,$record->origin_id]) }}">Ver partida de origen #{{ $record->origin_id }}</a></p>@endif
@if($preparation)
<h3>Preparación {{ $preparation->label }}</h3>
@foreach(json_decode($preparation->sources,true) as $source)<p><a href="{{ route('stock.trace',[$case,$source['lot']]) }}">Insumo de partida #{{ $source['lot'] }}</a> · {{ $source['quantity'] }}</p>@endforeach
@endif
@foreach($derived as $tanda)<p>Participó en {{ $tanda->label }} · {{ $tanda->status }}.</p>@endforeach
@foreach($linked as $child)<p><a href="{{ route('stock.trace',[$case,$child->id]) }}">Partida derivada #{{ $child->id }}</a> · {{ $child->quantity }} · {{ $child->blocked_at?'Inmovilizada':'Consultar saldo' }}</p>@endforeach
@foreach($origins as $origin)
<p><a href="{{ route('stock.trace',[$case,$origin->id]) }}">Origen #{{ $origin->id }}</a> {{ $origin->supplier }}
@if($origin->receipt_id) · <a href="{{ route('stock.order',[$case,$origin->order_id]) }}">Recepción #{{ $origin->receipt_id }} · compra #{{ $origin->order_id }}</a> @endif</p>
@endforeach
@foreach($returns as $return)
<p>Devolución #{{ $return->id }} de venta #{{ $return->sale_id }} @if($canFinance) · <a href="{{ route('entries.show',[$case,$return->entry_id]) }}">Asiento #{{ $return->entry_id }}</a> @endif</p>
@endforeach
@foreach($sales->unique('id') as $sale)
<p>@if($canFinance)<a href="{{ route('pos.ticket',[$case,$sale->id]) }}">Venta #{{ $sale->id }}</a>@else Venta #{{ $sale->id }} @endif · {{ $sale->business_on }} @if($canFinance) · <a href="{{ route('entries.show',[$case,$sale->entry_id]) }}">Asiento #{{ $sale->entry_id }}</a> @endif
@if(collect(json_decode($sale->snapshot,true)['allocations'])->contains('inferred',true)) · Vínculo inferido @endif</p>
@endforeach
</section>
<section class="panel"><h2>Registrar control</h2>
@foreach(['count'=>'Enviar conteo','waste'=>'Registrar merma','transfer'=>'Trasladar partida','supplier'=>'Devolver al proveedor','block'=>'Inmovilizar partida'] as $action=>$label)
@continue(($action==='supplier' && !$record->receipt_id) || !auth()->user()->can(in_array($action,['supplier','block'],true) ? 'posManage' : 'kitchenWork',$case))
<details><summary>{{ $label }}</summary>
<form action="{{ route('stock.control',[$case,$record->id,$action]) }}" method="post" class="form-stack" data-busy>@csrf
<input type="hidden" name="key" value="{{ $key }}">
@if($action!=='block')<label>{{ $action==='count'?'Cantidad contada':'Cantidad' }} ({{ $item->unit }})<input type="number" name="quantity" min="{{ $action==='count'?'0':'.0001' }}" step=".0001" required></label>@endif
@if($action==='supplier')<label>Fecha<input type="date" name="on" required value="{{ today()->toDateString() }}"></label>
<label>Número del respaldo externo en Documentos<input name="evidence" type="number" min="1"></label>@endif
@if($action==='transfer')<label>Destino<select name="location" required>@foreach($locations->except([$record->location_id]) as $id=>$loc)<option value="{{ $id }}">{{ $loc }}</option>@endforeach</select></label>@endif
@if($action==='waste')<label>Etapa de la pérdida<select name="stage" required><option value="">Elige etapa</option><option value="storage">Almacenamiento</option><option value="display">Exhibición y servicio</option><option value="preparation">Preparación</option><option value="other">Otra</option></select></label>@endif
<label>Motivo<input name="reason" minlength="4" maxlength="500" required></label><button class="btn btn-secondary">{{ $label }}</button>
</form></details>
@endforeach</section></div>
<section class="panel"><h2>Kárdex de la partida</h2>
<div class="table-wrap"><table><thead><tr><th scope="col">Fecha</th><th scope="col">Referencia</th><th scope="col">Movimiento</th><th scope="col">Cantidad</th>
@if($canFinance)<th scope="col">Valor USD</th>@endif<th scope="col">Nota</th></tr></thead><tbody>
@foreach($moves as $move)
<tr><td>{{ $move->occurred_on }}</td><td>{{ $move->reference }}
@can('account',$case)
@foreach([$move->reference,$move->reference.'-MP',$move->reference.'-PT'] as $reference)
@foreach($movementEntries->get($reference,collect()) as $entry)<a href="{{ route('entries.show',[$case,$entry->id]) }}">Asiento #{{ $entry->id }}</a>@endforeach
@endforeach @endcan</td>
<td>{{ ['sale'=>'Venta','receipt'=>'Recepción','waste'=>'Merma','blocked'=>'Inmovilización','preparation'=>'Retiro a cocina','production'=>'Producción lista','conversion'=>'Conversión documentada','count_loss'=>'Ajuste de conteo','transfer_out'=>'Salida por traslado','transfer_in'=>'Entrada por traslado','supplier_return'=>'Devolución a proveedor','sale_return'=>'Reingreso de venta','opening'=>'Apertura documentada'][$move->kind] ?? $move->kind }}</td>
<td>{{ $move->quantity }} {{ $item->unit }}</td>@if($canFinance)<td>{{ \App\Services\Operacion\Dinero::decimal($move->value) }}</td>@endif<td>@if($move->loss_stage){{ ['storage'=>'Almacenamiento','display'=>'Exhibición','preparation'=>'Preparación','other'=>'Otra etapa'][$move->loss_stage] }} · @endif{{ $move->note }}</td></tr>
@endforeach
</tbody></table></div>@include('layouts.pagination',['items'=>$moves])</section>
@endsection
