@extends('layouts.app')
@section('title','Compras e inventario')
@section('content')
<header class="page-head"><div><h1>{{ auth()->user()->can('posManage',$case) ? 'Compras e inventario' : (auth()->user()->can('account',$case) ? 'Inventario y trazabilidad' : 'Trabajo de hoy') }}</h1><p>Recibe pedidos, prepara porciones y comprueba qué hay disponible.</p></div>
@can('posManage',$case)<div class="actions"><a class="btn btn-primary" href="{{ route('stock.suggestions',$case) }}">Qué comprar</a><a class="btn btn-secondary" href="{{ route('stock.catalog',$case) }}">Catálogo y proveedores</a></div>@endcan</header>
@php($names=$items->keyBy('id'))
@php($supplierNames=$suppliers->pluck('name','id'))
@php($places=$locations->pluck('name','id'))
@php($qty=fn($value)=>(str_contains((string)$value,'.') ? rtrim(rtrim((string)$value,'0'),'.') : (string)$value))
@php($statuses=['draft'=>'Borrador','approved'=>'Autorizado','partial'=>'Recepción parcial','received'=>'Recibido'])
<div class="pos-stock-layout">
<section class="panel"><div class="group-title"><h2>Pedidos por recibir</h2><a href="{{ route('stock.history',[$case,'pedidos']) }}">Ver todos</a></div>
@can('posManage',$case)
<details @if($errors->has('supplier') || $errors->has('expected_on')) open @endif><summary>Preparar pedido</summary>
<form class="form-stack" action="{{ route('stock.create',$case) }}" method="post" data-busy>@csrf
<div class="form-row"><label>Proveedor<select name="supplier" required><option value="">Elige proveedor</option>@foreach($suppliers as $supplier)<option value="{{ $supplier->id }}" @selected(old('supplier')==$supplier->id)>{{ $supplier->name }}</option>@endforeach</select></label>
<label>Entrega prevista<input name="expected_on" type="date" required value="{{ old('expected_on',today()->toDateString()) }}"></label></div>
<div class="form-row"><label>Artículo<select name="lines[0][item]" required><option value="">Selecciona</option>@foreach($items->where('active',true)->where('policy','!=','none') as $item)<option value="{{ $item->id }}">{{ $item->name }} · {{ $item->purchase_unit ?? $item->unit }}</option>@endforeach</select></label>
<label>Cantidad<input name="lines[0][quantity]" required type="number" min=".0001" step=".0001" value="{{ old('lines.0.quantity') }}"></label>
<label>Precio por presentación USD<input name="lines[0][price]" required type="number" min="0" step=".01" value="{{ old('lines.0.price') }}"></label></div>
<details @if(old('lines.1.item')) open @endif><summary>Agregar más artículos al pedido</summary>
@for($i=1;$i<=3;$i++)
<div class="form-row"><label>Artículo adicional {{ $i }}<select name="lines[{{ $i }}][item]"><option value="">Selecciona</option>@foreach($items->where('active',true)->where('policy','!=','none') as $item)<option value="{{ $item->id }}" @selected(old('lines.'.$i.'.item')==$item->id)>{{ $item->name }} · {{ $item->purchase_unit ?? $item->unit }}</option>@endforeach</select></label>
<label>Cantidad<input name="lines[{{ $i }}][quantity]" type="number" min=".0001" step=".0001" value="{{ old('lines.'.$i.'.quantity') }}"></label>
<label>Precio por presentación USD<input name="lines[{{ $i }}][price]" type="number" min="0" step=".01" value="{{ old('lines.'.$i.'.price') }}"></label></div>
@endfor
</details>
<label>Nota<input name="note" value="{{ old('note') }}" maxlength="500"></label><button class="btn btn-primary">Guardar pedido</button>
</form></details>
@endcan
<div class="table-wrap"><table><thead><tr><th scope="col">Pedido y proveedor</th><th scope="col">Previsto</th><th scope="col">Estado</th></tr></thead><tbody>
@forelse($orders as $order)<tr><th scope="row"><a href="{{ route('stock.order',[$case,$order->id]) }}">Pedido #{{ $order->id }}</a><br><small>{{ $supplierNames[$order->supplier_id] ?? 'Proveedor archivado' }}</small></th><td>{{ $order->expected_on }}</td><td>{{ $statuses[$order->status] }}</td></tr>
@empty<tr><td colspan="3">Todavía no hay pedidos.</td></tr>@endforelse
</tbody></table></div></section>

<section class="panel"><div class="group-title"><h2>Tandas en curso</h2><a href="{{ route('stock.history',[$case,'tandas']) }}">Ver todas</a></div>
@can('kitchenWork',$case)<details @if(old('preparation_key') && $errors->any()) open @endif><summary>Empezar preparación</summary><form class="form-stack" method="post" action="{{ route('stock.start',$case) }}" data-busy>@csrf
<label>Receta de referencia<select name="recipe_id"><option value="">Sin versión previa</option>@foreach($recipes as $recipe)<option value="{{ $recipe->id }}">{{ $recipe->name }} · v{{ $recipe->version }} · producible {{ $recipe->possible_yield }}</option>@endforeach</select></label>
<label>Rendimiento estándar para guardar una nueva versión (opcional)<input type="number" step=".0001" min=".0001" name="expected_yield"></label>
<p>Una nueva versión toma como estándar los insumos de esta tanda. En tandas posteriores elige la versión y registra los insumos efectivamente utilizados.</p>
<input type="hidden" name="preparation_key" value="{{ old('preparation_key',$key) }}">
<label>Nombre de la tanda<input name="label" placeholder="Ej. Pollo · almuerzo · 2.ª tanda" required maxlength="120" value="{{ old('label') }}"></label>
<div class="form-row"><label>Producto listo<select name="output" required>@foreach($items->where('active',true)->where('policy','tracked') as $item)<option value="{{ $item->id }}">{{ $item->name }}</option>@endforeach</select></label>
<label>Ubicación de servicio<select name="location" required>@foreach($locations as $place)<option value="{{ $place->id }}">{{ $place->name }}</option>@endforeach</select></label></div>
@for($i=0;$i<3;$i++)
<div class="form-row">
<label>Insumo {{ $i+1 }}<select name="ingredients[{{ $i }}][item]" @required($i===0)><option value="">Selecciona</option>@foreach($items->where('active',true)->where('policy','tracked') as $item)<option value="{{ $item->id }}">{{ $item->name }} · {{ $item->unit }}</option>@endforeach</select></label>
<label>Cantidad en unidad base<input name="ingredients[{{ $i }}][quantity]" type="number" min=".0001" step=".0001" @required($i===0)></label>
<label>Partida física<select name="ingredients[{{ $i }}][lot]"><option value="">Sugerir por vencimiento</option>@foreach($usableLots as $lot)<option value="{{ $lot->id }}">#{{ $lot->id }} · {{ $names[$lot->item_id]->name }} · {{ $places[$lot->location_id] }}</option>@endforeach</select></label>
</div>
@endfor
<button class="btn btn-primary">Confirmar insumos</button>
</form></details>@endcan
@forelse($preparations as $prep)<article class="datum"><h3><a href="{{ route('stock.preparation',[$case,$prep->id]) }}">{{ $prep->label }}</a></h3>
<p>{{ ['preparing'=>'En preparación','yield_pending'=>'Rendimiento por resolver','ready'=>'Lista para servir','closed'=>'Cerrada'][$prep->status] }}
@if($prep->portions!==null) · {{ $qty($prep->portions) }} porciones @endif
@can('stockValue',$case)@if($prep->status==='ready' && $prep->conversion_cost===null) · Costo de conversión pendiente @endif @endcan</p>
@if(auth()->user()->can('kitchenWork',$case) && in_array($prep->status,['preparing','yield_pending']))
<form class="form-row" action="{{ route('stock.finish',[$case,$prep->id]) }}" method="post" data-busy>@csrf
<label>Porciones útiles<input name="portions" type="number" step=".0001" min="0" required></label>
@can('account',$case)<label>Conversión asignada USD<input name="conversion" type="number" step=".01" min="0"></label>@endcan
<label>Vencimiento<input name="expires_on" type="date" min="{{ today()->toDateString() }}" value="{{ old('expires_on') }}"></label><button class="btn btn-secondary">Lista para servir</button>
</form>
@elseif(auth()->user()->can('kitchenWork',$case) && $prep->status==='ready')
<details><summary>Conciliar y cerrar tanda</summary>
<form class="form-row" action="{{ route('stock.preparation.close',[$case,$prep->id]) }}" method="post" data-busy>@csrf
<label>Porciones que permanecen aptas<input name="counted" type="number" step=".0001" min="0" required></label>
<label>Porciones que salen ahora<input name="disposal" type="number" step=".0001" min="0" value="0"></label>
<label>Destino de la salida<select name="destination"><option value="waste">Merma</option><option value="internal">Consumo interno</option><option value="courtesy">Cortesía</option></select></label>
<label>Etapa de merma<select name="stage"><option value="display">Exhibición y servicio</option><option value="storage">Almacenamiento</option><option value="preparation">Preparación</option><option value="other">Otra</option></select></label>
<label>Observación y destino<input name="reason" minlength="5" maxlength="500" required></label><button class="btn btn-secondary">Registrar cierre de tanda</button>
</form></details>
@elseif($prep->closing)
@php($closing=json_decode($prep->closing,true))
<p>Vendidas {{ $closing['sold'] }} · devueltas {{ $closing['returned'] }} · pérdida registrada {{ $closing['loss'] }} · saldo contado {{ $closing['counted'] }}.</p>
@endif</article>@empty<p class="empty">Las tandas aparecen al confirmar sus insumos.</p>@endforelse
</section>
</div>
<section class="panel"><div class="group-title"><h2>Partidas con saldo</h2><a href="{{ route('stock.history',[$case,'partidas']) }}">Ver todas</a></div>
<details><summary>Cómo leer las existencias</summary><p>Físico es el saldo de la partida. Reservado corresponde a pedidos vigentes. Disponible propio indica cuánto puede utilizarse después de reservas y controles de aptitud.</p></details>
<div class="table-wrap" role="region" tabindex="0" aria-label="Saldos por partida"><table><thead><tr><th scope="col">Artículo</th><th scope="col">Ubicación</th><th scope="col">Proveedor o lote</th><th scope="col">Vence</th><th scope="col">Físico</th><th scope="col">Reservado</th><th scope="col">Disponible propio</th><th scope="col">Estado</th></tr></thead><tbody>
@forelse($lots as $lot)<tr><th scope="row"><a href="{{ route('stock.trace',[$case,$lot->id]) }}">{{ $names[$lot->item_id]->name }} · #{{ $lot->id }}</a></th>
<td>{{ $places[$lot->location_id] }}</td><td>{{ $lot->external_lot ?: ($supplierNames[$lot->supplier_id] ?? 'Partida interna') }}</td><td>{{ $lot->expires_on ?? 'Por confirmar' }}</td>
<td class="num">{{ $qty($lot->quantity) }} {{ $names[$lot->item_id]->unit }}</td><td class="num">{{ $qty($held->get($lot->id,0)) }} {{ $names[$lot->item_id]->unit }}</td><td class="num"><strong>{{ $qty($free->get($lot->id,0)) }} {{ $names[$lot->item_id]->unit }}</strong></td>
<td><x-status :value="$lot->lot_status" />@if($lot->lot_status !== 'consignment' && $lot->ownership === 'consignment') · En consignación @endif</td></tr>
@empty<tr><td colspan="8">Registra una recepción para consultar el saldo por partida.</td></tr>@endforelse
</tbody></table></div></section>
@can('posManage',$case)
<section class="panel"><h2>Conteos por revisar</h2>
@forelse($counts as $count)<article class="datum"><a href="{{ route('stock.trace',[$case,$count->lot_id]) }}">Partida #{{ $count->lot_id }}</a>
<p>Contado {{ $qty($count->counted) }} · Libro {{ $qty($count->expected) }} · {{ $count->reason }}</p>
<form data-confirm="¿Aprobar este conteo y aplicar el ajuste de inventario?" action="{{ route('stock.count.approve',[$case,$count->id]) }}" method="post" data-busy>@csrf<button class="btn btn-secondary">Aprobar conteo #{{ $count->id }}</button></form>
</article>@empty<p class="empty">No hay conteos por aprobar.</p>@endforelse
</section>
@endcan
@endsection
