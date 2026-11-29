@extends('layouts.app')
@section('title','Tanda de producción')
@section('content')
@if($recipe)
<section class="panel"><h2>{{ $recipe->name }} · versión {{ $recipe->version }}</h2>
<p>Rendimiento estándar {{ $recipe->expected_yield }} · obtenido {{ $prep->portions ?? 'pendiente' }}</p>
@can('stockValue',$case)<p>Costo de materiales de la tanda de referencia {{ \App\Services\Operacion\Dinero::decimal($standardCost) }} USD · tanda actual {{ \App\Services\Operacion\Dinero::decimal($prep->material_cost) }} USD</p>@endcan
@foreach($variance as $row)<p>{{ $row['name'] }} · estándar {{ $row['quantity'] }} {{ $row['unit'] }} · real {{ $row['actual'] }} · diferencia {{ bcsub($row['actual'],$row['quantity'],4) }}</p>@endforeach
</section>
@endif
<header class="page-head"><div><h1>{{ $prep->label }}</h1><p>{{ $item->name }} · Tanda #{{ $prep->id }} · {{ \Illuminate\Support\Carbon::parse($prep->created_at)->format('d/m/Y') }}</p></div>@can('stockRead',$case)<a class="btn btn-secondary" href="{{ route('stock.history',[$case,'tandas']) }}">Ver todas las tandas</a>@endcan</header>
<div class="grid-2">
<section class="panel"><h2>Insumos retirados</h2>
@foreach($sources as $source)<p>@can('stockRead',$case)<a href="{{ route('stock.trace',[$case,$source['lot']]) }}">Partida #{{ $source['lot'] }}</a>@else Partida #{{ $source['lot'] }}@endcan · {{ $source['quantity'] }} en unidad base.</p>@endforeach
<h2>Partidas preparadas</h2>
@forelse($outputs as $output)<p>@can('stockRead',$case)<a href="{{ route('stock.trace',[$case,$output->id]) }}">Partida #{{ $output->id }}</a>@else Partida #{{ $output->id }}@endcan · {{ $output->quantity }} en saldo.</p>@empty<p>Confirma el rendimiento para generar la partida.</p>@endforelse
</section>
<section class="panel"><h2>Rendimiento y salida</h2>
<p>Porciones útiles {{ $prep->portions ?? 'por confirmar' }}.</p>
@if($prep->closing)
@php($closure=json_decode($prep->closing,true))
<p>Vendidas {{ $closure['sold'] }} · devueltas {{ $closure['returned'] }} · merma {{ $closure['loss'] }} · sobrantes aptos {{ $closure['counted'] }}.</p>
@endif
@can('kitchenWork',$case)
@if(in_array($prep->status,['preparing','yield_pending'],true))
<form class="form-row" action="{{ route('stock.finish',[$case,$prep->id]) }}" method="post" data-busy>@csrf
<label>Porciones útiles<input name="portions" type="number" min="0" step=".0001" required></label>
<label>Vencimiento<input name="expires_on" type="date" min="{{ today()->toDateString() }}" value="{{ old('expires_on') }}"></label><button class="btn btn-primary">Confirmar rendimiento</button></form>
@endif
@endcan
@if(auth()->user()->can('stockValue',$case) || auth()->user()->can('evaluate',$case))
<h2>Valoración</h2>
<p>Materiales USD {{ \App\Services\Operacion\Dinero::decimal($prep->material_cost) }}.</p>
<p>Conversión {{ $prep->conversion_cost === null ? 'pendiente de asignar' : 'USD '.\App\Services\Operacion\Dinero::decimal($prep->conversion_cost) }}.</p>
@if((float)$prep->portions>0)<p>Costo {{ $prep->conversion_cost === null ? 'de materiales' : 'total' }} por porción USD {{ number_format(($prep->material_cost+($prep->conversion_cost ?? 0))/100/(float)$prep->portions,2) }}.</p>@endif
@endif
@can('account',$case)
@if($prep->status==='ready' && $prep->conversion_cost===null)
<details><summary>Asignar conversión respaldada antes de servir</summary>
<form class="form-row" action="{{ route('stock.conversion',[$case,$prep->id]) }}" method="post" data-busy>@csrf
<label>Costo de conversión USD<input name="amount" type="number" min="0" step=".01" required></label>
<label>Número del respaldo en Archivo<input name="evidence" type="number" min="1" required></label>
<button class="btn btn-secondary">Asignar costo</button></form></details>
@endif
@endcan
</section></div>
@endsection

