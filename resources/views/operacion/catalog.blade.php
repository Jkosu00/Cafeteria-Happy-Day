@extends('layouts.app')
@section('title','Catálogo y proveedores')
@section('content')
<header class="page-head"><div><h1>Catálogo y proveedores</h1><p>Define lo que vende la caja y cómo se recibe cada artículo.</p></div><a class="btn btn-secondary" href="{{ route('stock.index',$case) }}">Compras e inventario</a></header>
<div class="grid-2">
<section class="panel"><h2>Ubicaciones</h2><p>{{ $locations->pluck('name')->join(' · ') }}</p>
<form class="form-row" method="post" action="{{ route('stock.catalog.save',[$case,'location']) }}" data-busy>@csrf
<label>Nueva ubicación<input name="name" maxlength="100" required></label><button class="btn btn-secondary">Guardar ubicación</button></form></section>
<section class="panel"><h2>Proveedores</h2>
@foreach([null,...$suppliers->all()] as $provider)
<details><summary>{{ $provider?->name ?? 'Agregar proveedor' }}</summary>
<form class="form-stack" method="post" action="{{ route('stock.catalog.save',[$case,'supplier']) }}" data-busy>@csrf
<div class="form-row"><label>Nombre<input name="name" required value="{{ $provider?->name }}"></label>
<label>Modalidad<select name="mode"><option value="delivery">Entrega en el local</option><option value="pickup" @selected($provider?->mode==='pickup')>Viaje de compra</option></select></label>
<label>Anticipación en días<input name="lead_days" type="number" min="0" max="60" required value="{{ $provider?->lead_days ?? 0 }}"></label></div>
<fieldset class="form-row"><legend>Días acordados o de referencia</legend>
@foreach(['Lunes','Martes','Miércoles','Jueves','Viernes','Sábado','Domingo'] as $day)
<label class="check"><input type="checkbox" name="schedule[]" value="{{ $loop->iteration }}" @checked(in_array($loop->iteration,json_decode($provider?->schedule ?? '[]',true)))> {{ $day }}</label>
@endforeach</fieldset>
<label>Fuente y vigencia<input name="source" value="{{ $provider?->source }}" maxlength="500" required></label>
<input type="hidden" name="active" value="0"><label class="check"><input type="checkbox" name="active" value="1" @checked($provider?->active ?? true)> Activo</label>
<button class="btn btn-secondary">Guardar proveedor</button></form></details>
@endforeach
</section></div>
<section class="panel"><h2>Artículos y combos</h2>
@foreach([null,...$items->all()] as $item)
@php($composition=json_decode($item?->components ?? '[]',true))
@php($association=$links->get($item?->id,collect()))
<details><summary>{{ $item ? $item->name.' · '.$item->sku : 'Agregar artículo' }} @if($item && !$item->active) · Archivado @endif</summary>
<form class="form-stack" action="{{ route('stock.catalog.save',[$case,'item']) }}" method="post" data-busy>@csrf
<div class="form-row">
<label>Código<input name="sku" value="{{ $item?->sku }}" maxlength="40" required @readonly($item)></label>
<label>Nombre de caja<input name="name" value="{{ $item?->name }}" maxlength="120" required></label>
<label>Familia<input name="family" value="{{ $item?->family }}" maxlength="40" required></label></div>
<div class="form-row">
<label>Unidad base<input name="unit" value="{{ $item?->unit }}" maxlength="32" required></label>
<label>Presentación de compra<input name="purchase_unit" value="{{ $item?->purchase_unit }}" maxlength="32"></label>
<label>Unidades base por presentación<input name="pack" type="number" step=".0001" min=".0001" value="{{ $item?->pack ?? 1 }}" required></label>
<label>Control de existencia<select name="policy">@foreach(['tracked'=>'Por movimiento','periodic'=>'Por conteo periódico','none'=>'Sin consumo directo / combo'] as $policy=>$label)<option value="{{ $policy }}" @selected($item?->policy===$policy)>{{ $label }}</option>@endforeach</select></label></div>
<div class="form-row">
<label>Precio final de venta USD<input name="price" type="number" min=".01" step=".01" value="{{ $item?->price!==null ? \App\Services\Operacion\Dinero::decimal($item->price) : '' }}"></label>
<label>Tratamiento<select name="tax_kind">@foreach(['pending'=>'Pendiente','taxed'=>'Gravado de precio incluido','exempt'=>'Exento','excluded'=>'No sujeto'] as $kind=>$label)<option value="{{ $kind }}" @selected($item?->tax_kind===$kind)>{{ $label }}</option>@endforeach</select></label>
<label>Tasa % documentada<input name="tax_percent" type="number" min="0" max="100" step=".01" value="{{ $item?->tax_bps!==null ? \App\Services\Operacion\Dinero::decimal($item->tax_bps) : '' }}"></label></div>
<label>Fuente del precio, conversión y tratamiento<input name="source" value="{{ $item?->source }}" maxlength="500" required></label>
<div class="form-row"><input type="hidden" name="active" value="0"><label class="check"><input type="checkbox" name="active" value="1" @checked($item?->active ?? true)> Activo</label>
<input type="hidden" name="favorite" value="0"><label class="check"><input type="checkbox" name="favorite" value="1" @checked($item?->favorite)> Favorito de caja</label></div>
<div class="form-row">
@foreach(['preferred'=>'Proveedor principal','alternate'=>'Proveedor alterno'] as $name=>$label)
<label>{{ $label }}<select name="{{ $name }}"><option value="">Por definir</option>@foreach($suppliers->where('active',true) as $provider)<option value="{{ $provider->id }}" @selected($association->firstWhere('preferred',$name==='preferred')?->supplier_id===$provider->id)>{{ $provider->name }}</option>@endforeach</select></label>
@endforeach
</div>
<details @if($composition) open @endif><summary>Componentes de receta o combo</summary>
<p class="meta">Indica lo que consume una unidad al cobrar. Para un producto que ya sale de una tanda, controla la porción terminada sin volver a descontar sus ingredientes.</p>
@for($i=0;$i<max(3,count($composition));$i++)
<div class="form-row"><label>Artículo<select name="component[{{ $i }}][item]"><option value="">Selecciona</option>@foreach($items->whereNull('components')->where('id','!=',$item?->id) as $part)<option value="{{ $part->id }}" @selected(($composition[$i]['item'] ?? null)===$part->id)>{{ $part->name }} · {{ $part->unit }}</option>@endforeach</select></label>
<label>Cantidad<input name="component[{{ $i }}][quantity]" type="number" step=".0001" min=".0001" value="{{ $composition[$i]['quantity'] ?? '' }}"></label></div>
@endfor
</details>
<button class="btn btn-primary">Guardar artículo</button>
</form></details>
@endforeach
</section>
@endsection
