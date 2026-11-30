@extends('layouts.app')
@section('title','Qué comprar')
@section('content')
<header class="page-head"><div><h1>Qué comprar</h1><p>Proyecta existencias hasta la próxima reposición y deja una decisión documentada.</p></div>
<a class="btn btn-secondary" href="{{ route('stock.index',$case) }}">Compras e inventario</a></header>
<section class="panel"><h2>Calcular la siguiente compra</h2><form class="form-stack" action="{{ route('stock.suggest',$case) }}" method="post" data-busy>@csrf
<div class="form-row"><label>Artículo<select name="item" required>@foreach($products as $product)<option value="{{ $product->id }}" @selected(old('item')==$product->id)>{{ $product->name }} · {{ $product->unit }}</option>@endforeach</select></label>
<label>Proveedor<select name="supplier" required>@foreach($suppliers as $provider)<option value="{{ $provider->id }}" @selected(old('supplier')==$provider->id)>{{ $provider->name }} · {{ $provider->mode==='pickup'?'Viaje de compra':'Entrega' }}</option>@endforeach</select></label>
<label>Llegada prevista<input type="date" name="arrival" value="{{ old('arrival',today()->addDay()->toDateString()) }}" required></label>
<label>Fin de cobertura<input type="date" name="end" value="{{ old('end',today()->addDays(3)->toDateString()) }}" required></label></div>
<label>Método de demanda<select name="method"><option value="manual">Consumo estimado por día</option><option value="preparations" @selected(old('method')==='preparations')>Rendimiento de tandas observadas</option></select></label>
<details @if(old('method')==='preparations') open @endif><summary>Estimar desde porciones y rendimiento</summary>
<div class="form-row">
<label>Plato preparado<select name="prepared_item"><option value="">Selecciona plato</option>@foreach($products as $product)<option value="{{ $product->id }}" @selected(old('prepared_item')==$product->id)>{{ $product->name }}</option>@endforeach</select></label>
<label>Porciones previstas hasta la entrega siguiente<input name="forecast_portions" type="number" min="0" step=".0001" value="{{ old('forecast_portions') }}"></label></div>
</details>
<div class="form-row">
@foreach(['daily'=>'Consumo diario estimado','safety'=>'Existencia de seguridad','reserved'=>'Reservas adicionales','limit'=>'Límite por espacio o vida útil','price'=>'Precio por empaque USD','budget'=>'Presupuesto USD'] as $name=>$label)
<label>{{ $label }}<input name="{{ $name }}" type="number" min="0" step="{{ in_array($name,['price','budget'])?'.01':'.0001' }}" value="{{ old($name) }}" @required($name==='safety')></label>
@endforeach</div>
<label>Origen del consumo y del precio<input name="source" value="{{ old('source') }}" minlength="5" maxlength="500" required placeholder="Ej. Conteo y consumo de tres jornadas comparables"></label>
<p class="meta">Usa la unidad base para demanda y reservas. Si falta una base de consumo, registra un conteo o justifica un objetivo manual.</p>
<button class="btn btn-primary">Calcular sugerencia</button></form></section>
@foreach($records as $record)
@php($saved=json_decode($record->snapshot,true))
<section class="panel" id="sugerencia-{{ $record->id }}">
<div class="group-title"><h2>{{ $saved['item'] }} · {{ $saved['supplier'] }}</h2><span>{{ ['proposed'=>'Por revisar','accepted'=>'Aceptada','delayed'=>'Pospuesta','discarded'=>'Descartada'][$record->status] }}</span></div>
<div class="hd-state-grid"><div>Libre <strong>{{ $saved['free'] }} {{ $saved['unit'] }}</strong></div><div>Entradas a tiempo <strong>{{ $saved['incoming'] }} {{ $saved['unit'] }}</strong></div><div>Pedir <strong>{{ $saved['final_packs'] }} empaques</strong></div></div>
<p>Demanda {{ $saved['forecast'] }} {{ $saved['unit'] }} en {{ $saved['days'] }} días · Faltan {{ $saved['need'] }} {{ $saved['unit'] }} · {{ $saved['pack'] }} por empaque.</p>
<p>Primera fecha con faltante {{ $saved['first_shortage'] ?? 'sin faltante en la proyección' }}. Solicitar el {{ $saved['request_on'] }}. Capital {{ $saved['capital']===null?'pendiente de precio':'USD '.\App\Services\Operacion\Dinero::decimal($saved['capital']) }}.</p>
@if($saved['early_shortage'])<p class="notice notice-info">Habrá un faltante antes de la llegada elegida. Considera adelantar la entrega o revisar otro proveedor.</p>@endif
@if($saved['uncovered']>0)<p class="notice notice-info">Con el límite indicado quedan {{ $saved['uncovered'] }} {{ $saved['unit'] }} sin cubrir.</p>@endif
@if($saved['final_packs']===$saved['packs'] && bccomp($saved['proposed'],$saved['need'],4)>0)<p class="meta">La presentación comercial deja {{ bcsub($saved['proposed'],$saved['need'],4) }} {{ $saved['unit'] }} adicionales.</p>@endif
<details><summary>Ver entregas y pedidos pendientes</summary>
@forelse($saved['commitments'] ?? [] as $incoming)
<p><a href="{{ route('stock.order',[$case,$incoming['id']]) }}">Pedido #{{ $incoming['id'] }}</a> · Autorizado para recepción · {{ $incoming['expected_on'] }} · {{ $incoming['quantity'] }} {{ $saved['unit'] }}.</p>
@empty<p>Sin pedidos autorizados para esta proyección.</p>@endforelse
@foreach($saved['pending_approval'] ?? [] as $draft)
<p><a href="{{ route('stock.order',[$case,$draft['id']]) }}">Pedido #{{ $draft['id'] }}</a> · Pendiente de autorización · {{ $draft['quantity'] }} {{ $saved['unit'] }} excluidas del cálculo.</p>
@endforeach
</details>
<details><summary>Ver cálculo por día</summary><p>{{ $saved['input']['source'] }}</p>
@if($saved['sample'] ?? null)
@php($sample=$saved['sample'])
<p>{{ $sample['product'] }} · {{ count($sample['batches']) }} tandas en {{ $sample['coverage_days'] }} días. Porciones listas con vigencia documentada {{ $sample['ready'] }} · porciones por producir {{ $sample['pending'] }}. Rendimiento {{ $sample['ratio'] }} {{ $saved['unit'] }}/porción ({{ $sample['min'] }} a {{ $sample['max'] }}).</p>
@endif
<table><thead><tr><th scope="col">Fecha</th><th scope="col">Saldo utilizable</th><th scope="col">Sin cubrir</th></tr></thead><tbody>@foreach($saved['projection'] as $day)
<tr><td>{{ $day['date'] }}</td><td>{{ $day['balance'] }}</td><td>{{ $day['uncovered'] }}</td></tr>@endforeach</tbody></table></details>
@if($record->order_id)<a href="{{ route('stock.order',[$case,$record->order_id]) }}">Abrir pedido #{{ $record->order_id }}</a>@endif
@if($record->status==='proposed')
<form action="{{ route('stock.decide',[$case,$record->id]) }}" method="post" class="form-row" data-busy>@csrf
<label>Decisión<select name="status"><option value="accepted">Preparar pedido borrador</option><option value="delayed">Posponer</option><option value="discarded">Descartar</option></select></label>
<label>Cambiar cantidad de empaques<input name="packs" type="number" min="1"></label><label>Motivo<input name="reason" minlength="5" maxlength="500" required></label>
<button class="btn btn-secondary">Guardar decisión</button></form>
@else<p class="meta">{{ $record->reason }}</p>@endif
</section>
@endforeach
@include('layouts.pagination',['items'=>$records])
@endsection
