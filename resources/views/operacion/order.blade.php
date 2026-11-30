@extends('layouts.app')
@section('title','Pedido a proveedor')
@section('content')
@php($money=\App\Services\Operacion\Dinero::decimal(...))
@php($state=['draft'=>'Borrador','approved'=>'Autorizado','partial'=>'Recepción parcial','received'=>'Recibido'][$record->status])
<header class="page-head"><div><h1>Pedido #{{ $record->id }}</h1><p>{{ $supplier?->name }} · {{ $state }} · Previsto {{ $record->expected_on }}</p></div>
<a class="btn btn-secondary" href="{{ route('stock.index',$case) }}">Compras e inventario</a></header>
<section class="panel"><h2>Cantidades del pedido</h2>@if($record->note)<p>{{ $record->note }}</p>@endif
<div class="table-wrap"><table><thead><tr><th scope="col">Artículo</th><th scope="col">Presentación</th><th scope="col">Pedido</th><th scope="col">Aceptado</th><th scope="col">Pendiente</th>@can('stockValue',$case)<th scope="col">Precio USD</th>@endcan</tr></thead><tbody>
@foreach($lines as $line)<tr><th scope="row">{{ $items[$line->item_id] }}</th><td>{{ $line->unit }}</td><td>{{ $line->quantity }}</td><td>{{ $line->accepted }}</td><td>{{ bcsub($line->quantity,$line->accepted,4) }}</td>@can('stockValue',$case)<td>{{ $money($line->pack_price) }}</td>@endcan</tr>@endforeach
</tbody></table></div>
@can('posManage',$case)
@if($record->status==='draft')<form action="{{ route('stock.approve',[$case,$record->id]) }}" method="post" data-busy>@csrf<button class="btn btn-primary">Autorizar pedido</button></form>@endif
@endcan</section>
@if(auth()->user()->can('kitchenWork',$case) && in_array($record->status,['approved','partial']))
<section class="panel"><h2>Recibir compra</h2>
<form class="form-stack" action="{{ route('stock.receive',[$case,$record->id]) }}" method="post" data-busy>@csrf
<input type="hidden" name="key" value="{{ old('key',$key) }}">
<div class="form-row"><label>Fecha real<input name="on" type="date" required value="{{ old('on',today()->toDateString()) }}"></label>
<label>Ubicación<select name="location" required>@foreach($locations as $loc)<option value="{{ $loc->id }}" @selected(old('location')==$loc->id)>{{ $loc->name }}</option>@endforeach</select></label></div>
@foreach($lines as $line)
@continue(bccomp($line->quantity,$line->accepted,4)===0)
@for($part=0;$part<2;$part++)
@php($i=$loop->index*2+$part)
@if($part===1)<details><summary>Registrar otra partida del mismo artículo</summary>@endif
<fieldset class="datum"><legend>{{ $items[$line->item_id] }} · {{ $line->unit }}</legend>
<input name="lines[{{ $i }}][item]" type="hidden" value="{{ $line->item_id }}">
<div class="form-row">
<label>Aceptado<input name="lines[{{ $i }}][accepted]" type="number" step=".0001" min="0" value="{{ old('lines.'.$i.'.accepted','0') }}" required></label>
<label>Rechazado<input name="lines[{{ $i }}][rejected]" type="number" step=".0001" min="0" value="{{ old('lines.'.$i.'.rejected','0') }}"></label>
@can('posManage',$case)<label>Precio real por presentación USD<input name="lines[{{ $i }}][actual_price]" type="number" step=".01" min="0" value="{{ old('lines.'.$i.'.actual_price') }}"></label>@endcan
<label>Propiedad<select name="lines[{{ $i }}][ownership]"><option value="own">Compra propia</option><option value="consignment">En consignación</option></select></label>
</div><div class="form-row">
<label>Lote de etiqueta<input name="lines[{{ $i }}][external_lot]" maxlength="100" value="{{ old('lines.'.$i.'.external_lot') }}"></label>
<label>Vencimiento<input name="lines[{{ $i }}][expires_on]" type="date" value="{{ old('lines.'.$i.'.expires_on') }}"></label>
<label>Motivo de rechazo<input name="lines[{{ $i }}][reason]" maxlength="300" value="{{ old('lines.'.$i.'.reason') }}"></label></div>
</fieldset>@if($part===1)</details>@endif
@endfor
@endforeach
@if(auth()->user()->can('account',$case) || (\App\Support\BusinessWorkspace::technical() && auth()->user()->can('posManage',$case)))
<details @if(old('combined')) open @endif><summary>Registrar también la factura de esta recepción</summary>
<label class="check"><input type="checkbox" name="combined" value="1" @checked(old('combined'))> Vincular factura al guardar</label>
<div class="form-row"><label>Folio<input name="invoice[folio]" maxlength="100" value="{{ old('invoice.folio') }}"></label>
<label>Total de la factura USD<input name="invoice[total]" type="number" step=".01" min=".01" value="{{ old('invoice.total') }}"></label>
<label>Vencimiento de la factura<input name="invoice[due_on]" type="date" value="{{ old('invoice.due_on') }}"></label>
<label>Respaldo externo<select name="invoice[evidence]"><option value="">Selecciona documento</option>@foreach($evidence as $file)<option value="{{ $file->id }}">{{ $file->title }}</option>@endforeach</select></label></div>
</details>
@endif
<button class="btn btn-primary">Guardar recepción</button>
</form></section>
@endif
<section class="panel"><h2>Recepciones registradas</h2>
@forelse($receipts as $receipt)
@php($detail=json_decode($receipt->detail,true))
<article class="datum"><h3>Recepción #{{ $receipt->id }} · {{ $receipt->received_on }}</h3>
@foreach($detail as $line)<p>{{ $items[$line['item']] }} · {{ $line['accepted'] }} {{ $line['unit'] }} aceptado · {{ $line['rejected'] }} rechazado
@if($line['lot']) · <a href="{{ route('stock.trace',[$case,$line['lot']]) }}">Ver partida #{{ $line['lot'] }}</a>@endif
@if($line['reason']) · {{ $line['reason'] }}@endif</p>@endforeach
@if(auth()->user()->can('account',$case) || (\App\Support\BusinessWorkspace::technical() && auth()->user()->can('posManage',$case)))
@if($receipt->entry_id)<p><a href="{{ route('entries.show',[$case,$receipt->entry_id]) }}">Ver asiento de recepción</a></p>@endif
@if($invoice=$invoices->get($receipt->id))
<p>Factura {{ $invoice->folio }} · USD {{ $money($invoice->total) }} · vence {{ $invoice->due_on }} · <a href="{{ route('entries.show',[$case,$invoice->entry_id]) }}">Ver obligación</a></p>
@elseif(array_sum(array_column($detail,'value'))>0)
<details><summary>Vincular factura externa</summary><form method="post" action="{{ route('stock.invoice',[$case,$receipt->id]) }}" class="form-row" data-busy>@csrf
<label>Folio externo<input name="folio" maxlength="100" required></label>
<label>Fecha<input name="on" type="date" required value="{{ today()->toDateString() }}"></label>
<label>Vencimiento<input name="due_on" type="date" required></label>
<label>Total USD<input name="total" type="number" min=".01" step=".01" required value="{{ $money(array_sum(array_column($detail,'value'))) }}"></label>
<label>Documento<select name="evidence"><option value="">Selecciona respaldo</option>@foreach($evidence as $file)<option value="{{ $file->id }}">{{ $file->title }}</option>@endforeach</select></label>
<button class="btn btn-secondary">Registrar factura</button></form></details>
@endif
@endif</article>
@empty<p class="empty">El historial aparecerá al recibir la primera entrega.</p>@endforelse
</section>
@endsection
