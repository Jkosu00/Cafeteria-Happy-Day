@extends('layouts.app')
@section('title','Mostrador')
@section('content')
<header class="page-head">
<div><h1>{{ $shift?->status==='open' && $shift->business_on===today()->toDateString() ? 'Vender' : 'Mi turno' }}</h1><p>{{ $shift?->status==='open' ? 'Turno abierto · '.$shift->business_on : 'Abre tu turno para cobrar.' }}</p></div>
<div class="actions">@can('posInspect',$case)<a class="btn btn-secondary" href="{{ route('pos.overview',$case) }}">Control diario</a>@endcan
@can('posManage',$case)<a class="btn btn-secondary" href="{{ route('pos.settings',$case) }}">Configurar caja</a>@endcan</div>
</header>
@if(!$periodOpen)<p class="notice notice-info">Pide a Contabilidad que abra el periodo de hoy antes de registrar ventas.</p>@endif

@if($shift?->status==='open' && $shift->business_on===today()->toDateString())
<section class="pos-workbench" data-pos data-period-open="{{ $periodOpen ? '1' : '0' }}" data-restore='{{ json_encode(old('lines',[]),JSON_THROW_ON_ERROR) }}'>
<div class="panel pos-menu">
  <div class="group-title"><h2>Productos</h2><label>Buscar por nombre o código<input type="search" data-pos-search autocomplete="off"></label></div>
  <label class="pos-category">Categoría<select data-pos-category><option value="">Todas las categorías</option>@foreach($items->pluck('family')->filter()->unique()->sort() as $family)<option>{{ $family }}</option>@endforeach</select></label>
  <a class="pos-cart-jump" href="#pedido-actual">Ir al pedido actual</a>
  <div class="pos-products">
  @foreach($items as $item)
    @php($stock = $availability[$item->id])
    <button type="button" class="pos-product" data-category="{{ $item->family }}" data-stock='{{ json_encode($stock['tracked'], JSON_THROW_ON_ERROR) }}' data-balances='{{ json_encode($stock['balances'], JSON_THROW_ON_ERROR) }}' data-stock-valid="{{ (int)$stock['valid'] }}" data-stock-periodic="{{ (int)$stock['periodic'] }}" @disabled($stock['available'] === '0.0000') data-item="{{ $item->id }}" data-price="{{ $item->price }}" data-version="{{ $item->version }}" data-name="{{ $item->name }}" data-search="{{ $item->sku.' '.$item->name.' '.$item->family }}">
        <small>{{ $item->family }} · {{ $item->unit }}</small><strong>{{ $item->name }}</strong><span>USD {{ \App\Services\Operacion\Dinero::decimal($item->price) }}</span>
        <small data-pos-stock>{{ $stock['available'] === '0.0000' ? 'No disponible' : ($stock['available'] !== null ? rtrim(rtrim($stock['available'],'0'),'.').' disponibles' : ($stock['periodic'] ? 'Existencia por confirmar' : 'Sin control de stock')) }}</small>
    </button>
  @endforeach
  </div>
  <p data-pos-empty class="empty" @if($items->isNotEmpty()) hidden @endif>{{ $items->isEmpty() ? 'El catálogo todavía no tiene productos habilitados para vender.' : 'No encontramos productos con esa búsqueda.' }}</p>
</div>
<form id="pedido-actual" tabindex="-1" class="panel form-stack pos-checkout" method="post" action="{{ route('pos.charge',$case) }}" data-pos-form data-busy>
@csrf
<input type="hidden" name="shift" value="{{ $shift->id }}"><input type="hidden" name="key" value="{{ old('key',$key) }}">
<h2>Pedido actual</h2>
<div data-pos-lines></div><p class="muted" data-pos-stock-status role="status" hidden>El pedido supera las existencias aptas. Ajusta las cantidades.</p><p class="empty" data-pos-cart-empty>Selecciona un producto para empezar.</p>
<p data-pos-discounts hidden>Descuentos del pedido <strong></strong></p>
<p class="pos-total">Total a cobrar <strong data-pos-total aria-live="polite">USD 0.00</strong></p>
<label class="check"><input type="checkbox" name="takeaway" value="1" @checked(old('takeaway'))> Para llevar</label>
<div class="actions"><button class="btn btn-secondary" type="button" data-fill-cash>Todo en efectivo</button><button class="btn btn-secondary" type="button" data-fill-card>Todo con tarjeta</button></div>
<details data-pos-mixed @if((float)old('payments.1.applied')+(float)old('payments.2.applied')+(float)old('payments.3.applied')>0) open @endif>
<summary>Distribuir pago o registrar crédito</summary>
<div class="form-row">
@foreach($labels as $method=>$label)
  <label>{{ $label }} USD<input name="payments[{{ $loop->index }}][applied]" inputmode="decimal" type="number" min="0" step=".01" required value="{{ old('payments.'.$loop->index.'.applied','0') }}" data-pos-tender="{{ $method }}"></label>
  <input type="hidden" name="payments[{{ $loop->index }}][method]" value="{{ $method }}">
@endforeach
</div>
<div class="form-row" data-pos-credit hidden>
<label>Cliente<input name="customer" maxlength="150" value="{{ old('customer') }}"></label><label>Vencimiento<input name="due_on" type="date" min="{{ today()->toDateString() }}" value="{{ old('due_on') }}"></label>
</div>
</details>
<label data-pos-cash-field>Efectivo entregado USD<input name="payments[0][received]" inputmode="decimal" type="number" min="0" step=".01" value="{{ old('payments.0.received') }}" data-pos-received></label>
<div class="pos-payment-summary">
    <p data-pos-balance role="status"></p>
    <p>Vuelto <strong data-pos-change>USD 0.00</strong></p>
</div>

<details @if(old('document')==='credit_fiscal') open @endif><summary>Comprobante académico</summary>
<label>Tipo de comprobante<select name="document" data-pos-document>
<option value="invoice">Comprobante de venta</option><option value="credit_fiscal" @selected(old('document')==='credit_fiscal')>Comprobante con receptor ficticio</option>
</select></label>
<div class="form-row" data-pos-receiver hidden>
<label>Razón social ficticia<input name="receiver[name]" maxlength="140" value="{{ old('receiver.name') }}"></label>
<label>Registro ficticio<input name="receiver[registration]" placeholder="FICT-001" maxlength="40" value="{{ old('receiver.registration') }}"></label>
<label>Actividad ficticia<input name="receiver[activity]" maxlength="140" value="{{ old('receiver.activity') }}"></label>
<label>Dirección ficticia<input name="receiver[address]" maxlength="160" value="{{ old('receiver.address') }}"></label>
</div></details>
<button class="btn btn-primary" type="submit" data-pos-submit data-busy-label="Guardando venta…" disabled>Cobrar</button>
<noscript><p>Activa JavaScript para usar el carrito de mostrador.</p></noscript>
</form>
<template data-pos-line>
<div class="pos-line">
<div><strong data-pos-line-name></strong><small data-pos-line-price class="muted"></small></div>
<input type="hidden" data-pos-item><input type="hidden" data-pos-version>
<label>Cantidad<input type="number" min=".0001" step=".0001" required data-pos-quantity></label>
@can('posManage',$case)<label>Descuento USD<input type="number" min="0" step=".01" data-pos-discount></label>@endcan
<button type="button" class="btn btn-secondary" data-pos-remove>Quitar</button>
</div>
</template>
</section>
@endif

@if($shift?->status==='open' && $openDebts->isNotEmpty())
<section class="panel"><details><summary>Recibir abono de un cliente</summary>
<form method="post" action="{{ route('pos.collect',$case) }}" class="form-row" data-busy>@csrf
<input type="hidden" name="shift" value="{{ $shift->id }}"><input type="hidden" name="key" value="{{ old('key',$key) }}">
<label>Venta a crédito<select name="original" required>@foreach($openDebts as $debt)<option value="{{ $debt->id }}">{{$debt->party }} · pendiente USD {{ $debt->balance() }}</option>@endforeach</select></label>
<label>Importe USD<input name="amount" type="number" step=".01" min=".01" required></label>
<label>Medio<select name="method"><option value="cash">Efectivo</option><option value="transfer">Transferencia</option></select></label>
@if($case->scope==='real')<label>Número de respaldo en Documentos<input name="evidence" type="number" min="1" required></label>@endif
<button class="btn btn-secondary">Registrar abono</button>
</form></details>@include('layouts.pagination',['items'=>$openDebts])</section>
@endif
@if($shift?->status==='open')
<section class="panel"><h2>Contar caja</h2><p>Cuenta el efectivo y verifica tarjeta y transferencias antes de consultar la diferencia.</p>
<form class="form-row" data-confirm="¿Enviar el conteo para cerrar el turno?" action="{{ route('pos.close',[$case,$shift->id]) }}" method="post" data-busy>@csrf
@foreach(['cash'=>'Efectivo contado USD','card'=>'Tarjeta verificada USD','transfer'=>'Transferencia verificada USD'] as $field=>$label)
<label>{{ $label }}<input type="number" step=".01" min="0" name="{{ $field }}" value="{{ old($field) }}" required></label>
@endforeach
<label>Comentario<input name="note" maxlength="500" value="{{ old('note') }}"></label>
@if($receivers->isNotEmpty())
<label>Entregar turno a<select name="receiver"><option value="">Cerrar sin relevo</option>
@foreach($receivers as $receiver)<option value="{{ $receiver->id }}" @selected(old('receiver')==$receiver->id)>{{ $receiver->name }}</option>@endforeach
</select></label>@endif
<button class="btn btn-primary">Enviar conteo</button></form>
@can('posManage',$case)
<details><summary>Movimiento de efectivo</summary>
<form class="form-row" action="{{ route('pos.cash',$case) }}" method="post" data-busy>@csrf
<input type="hidden" name="shift" value="{{ $shift->id }}"><input type="hidden" name="key" value="{{ $key }}">
<label>Tipo<select name="kind"><option value="deposit">Aporte de efectivo</option><option value="withdraw">Retiro del propietario</option><option value="bank">Trasladar a banco</option></select></label>
<label>Importe USD<input type="number" min=".01" step=".01" name="amount" required></label><label>Motivo<input name="reason" minlength="5" required></label><button class="btn btn-secondary">Registrar movimiento</button>
</form></details>
@endcan
</section>
@elseif($shift?->status==='review')
<p class="notice notice-info">El último conteo requiere revisión de gerencia.</p>
@else
<section class="panel"><h2>Abrir turno</h2>
@if($registers->isEmpty())
<p class="empty">Gerencia debe crear una caja antes de abrir el turno.</p>
@else
<form method="post" action="{{ route('pos.open',$case) }}" class="form-row" data-busy>@csrf
<label>Caja<select name="register" required>@foreach($registers as $drawer)<option value="{{ $drawer->id }}">{{ $drawer->name }}</option>@endforeach</select></label>
<label>Fondo contado USD<input name="opening" type="number" step=".01" min="0" required value="{{ old('opening','0') }}"></label>
<button class="btn btn-primary">Abrir turno</button></form>
@endif
</section>
@endif

@if($closed=$shifts->first(fn($record)=>$record->closing))
@php($summary=json_decode($closed->closing,true,512,JSON_THROW_ON_ERROR))
<section class="panel"><h2>Último conteo</h2><p>{{ $closed->business_on }} · {{ $closed->status==='closed' ? 'Cerrado' : 'En revisión' }}</p>
@if(isset($summary['handover']))<p>{{ isset($summary['handover']['accepted_at']) ? 'Relevo confirmado' : 'El relevo espera el conteo de recepción' }}</p>@endif
<div class="table-wrap"><table><thead><tr><th scope="col">Medio</th><th scope="col">Contado USD</th><th scope="col">Esperado USD</th><th scope="col">Diferencia USD</th></tr></thead><tbody>
@foreach($summary['counted'] as $method=>$value)
<tr><th scope="row">{{ $labels[$method] }}</th><td>{{ \App\Services\Operacion\Dinero::decimal($value) }}</td><td>{{ \App\Services\Operacion\Dinero::decimal($summary['expected'][$method]) }}</td><td>{{ \App\Services\Operacion\Dinero::decimal($summary['difference'][$method]) }}</td></tr>
@endforeach
</tbody></table></div></section>
@endif

<section class="panel"><h2>Mis ventas</h2><div class="table-wrap"><table><thead><tr><th scope="col">Venta</th><th scope="col">Fecha</th><th class="num" scope="col">Total USD</th></tr></thead><tbody>
@forelse($sales as $sale)<tr><td><a href="{{ route('pos.ticket',[$case,$sale->id]) }}">Ver comprobante #{{ $sale->id }}</a></td><td>{{ $sale->business_on }}</td><td class="num">{{ \App\Services\Operacion\Dinero::decimal($sale->total) }}</td></tr>
@empty<tr><td colspan="3">Todavía no tienes ventas en el mostrador.</td></tr>@endforelse
</tbody></table></div>@include('layouts.pagination',['items'=>$sales])</section>
@endsection
