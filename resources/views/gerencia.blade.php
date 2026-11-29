@extends('layouts.app')
@section('title','Panel gerencial')
@section('content')
<header class="page-head"><div><h1>Panel gerencial</h1><p>{{ $case->name }} · Importes en USD</p></div></header>
@if(!$period)
<section class="panel"><h2>Sin períodos contables</h2><p>El análisis estará disponible al abrir el primer período.</p></section>
@else
@php
    $usd = fn($v)=>\App\Services\Operacion\Dinero::decimal((int)$v);
    $metrics = ['sales'=>'Ventas netas','cost'=>'Costo de ventas','gross'=>'Utilidad bruta','expenses'=>'Gastos','operating'=>'Resultado operativo','cash'=>'Flujo neto de efectivo'];
    $recommendations = ['Estrellas'=>'Protege la disponibilidad y la calidad.','Caballos de batalla'=>'Revisa porciones, costo y precio sin comprometer la demanda.',
        'Enigmas'=>'Prueba mayor visibilidad en el menú.','Perros'=>'Evalúa reformular o retirar tras revisar su función en el menú.'];
@endphp
<div class="management">
<form method="get" class="panel form-row" aria-label="Filtros del panel">
<label>Período contable<select name="period">@foreach($periods as $p)<option value="{{ $p->id }}" @selected($p->id===$period->id)>{{ $p->starts_on->format('d/m/Y') }} – {{ $p->ends_on->format('d/m/Y') }}</option>@endforeach</select></label>
<label>Categoría<select name="family"><option value="">Todas</option>@foreach($families as $family)<option @selected(request('family')===$family)>{{ $family }}</option>@endforeach</select></label>
<label>Producto<select name="item"><option value="">Todos</option>@foreach($catalog as $item)<option value="{{ $item->id }}" @selected(request('item')==$item->id)>{{ $item->name }}</option>@endforeach</select></label>
<button class="btn btn-primary">Consultar</button>
</form>
<nav class="actions" aria-label="Secciones del panel"><a href="#resultados">Resultados</a><a href="#operacion">Operación</a><a href="#productos">Productos</a><a href="#menu">Menú</a><a href="#equilibrio">Equilibrio</a><a href="#origen">Fuentes</a></nav>

<section id="resultados"><h2>Resultados del negocio</h2><p>Mayor publicado del período. Los filtros de categoría y producto se aplican al análisis del menú.</p>
<div class="mg-cards">@foreach($metrics as $key=>$label)<article class="panel mg-tile" data-metric="{{ $key }}"><h3>{{ $label }}</h3><strong>{{ $usd($ledger[$key]) }}</strong>
@if($before)<p>Anterior {{ $usd($before[$key]) }} · cambio {{ $usd($ledger[$key]-$before[$key]) }}</p>@endif
<details><summary>Detalle de {{ mb_strtolower($label) }}</summary>
<p>{{ ['sales'=>'Crédito neto de la cuenta de ventas 4101.','cost'=>'Débito neto del costo registrado en 5101.','gross'=>'Ventas netas menos costo de ventas.','expenses'=>'Cuentas de gasto del período, excluido el costo de ventas.','operating'=>'Utilidad bruta menos gastos del período.','cash'=>'Movimiento de caja y bancos sin el asiento de apertura.'][$key] }}</p>
@can('bookRead',$case)<a href="{{ route('periods.worksheet',[$case,$period]) }}#estado-{{ $key==='cash' ? 'flujo-de-efectivo' : 'estado-de-resultados' }}">Ver estados del período</a>@else<a href="#origen">Consultar fuentes</a>@endcan</details></article>@endforeach</div>
@if($previous)<p>Comparación con {{ $previous->starts_on->format('d/m/Y') }} – {{ $previous->ends_on->format('d/m/Y') }}.</p>@endif
@if($before)
<figure><figcaption>Ventas netas y utilidad bruta por período · USD</figcaption>
@php($scale=max(1,abs($before['sales']),abs($before['gross']),abs($ledger['sales']),abs($ledger['gross'])))
@foreach(['Anterior'=>$before,'Seleccionado'=>$ledger] as $label=>$values)
<h3>{{ $label }}</h3>@foreach(['sales'=>'Ventas','gross'=>'Utilidad bruta'] as $key=>$name)
<div class="mg-bar"><span>{{ $name }}</span><meter aria-label="{{ $name }} en valor absoluto" value="{{ abs($values[$key]) }}" min="0" max="{{ $scale }}"></meter><span>{{ $usd($values[$key]) }}</span></div>
@endforeach @endforeach</figure>@endif

</section>

<section class="panel" id="operacion"><h2>Inventario, cartera y operación</h2>
<p>Al cierre del período · Por cobrar {{ $usd($debts->get('1103',0)) }} · Por pagar {{ $usd(-$debts->get('2101',0)) }} · Pérdidas y mermas contabilizadas (5106) {{ $usd($ledger['loss']) }}.</p>
<p>Ahora · Inventario propio {{ $usd($stockValue) }} · Pedidos pendientes de entrega {{ $orders }} · Partidas con saldo {{ $lots->sum() }}.</p>
<div class="stock-alerts" aria-label="Control de vencimientos">@foreach(['expired'=>'Vencidas','soon'=>'Próximas a vencer','blocked'=>'Inmovilizadas'] as $state=>$label)
<a class="btn btn-secondary" href="{{ route('stock.history',[$case,'partidas','status'=>$state]) }}">{{ $label }} <strong>{{ $lots->get($state,0) }}</strong></a>@endforeach</div>
</section>

<section id="productos" class="panel"><h2>Rentabilidad histórica por producto</h2>
<p>Las categorías corresponden al catálogo actual. Los importes y las unidades corresponden al período seleccionado.</p>
<p>Más vendido: {{ $topUnits?->name ?? 'Sin base' }}. Mayor utilidad bruta positiva con costo cubierto: {{ $topGross?->name ?? 'Sin base' }}.</p>
<div class="table-wrap" tabindex="0" role="region" aria-label="Resultados históricos por producto"><table><thead><tr>
@foreach(['Producto','Unidades netas','Ingresos netos','Descuentos otorgados','Reembolsos','Costo histórico','Utilidad bruta','Margen bruto','Contribución directa','Resultado'] as $label)<th scope="col">{{ $label }}</th>@endforeach
</tr></thead><tbody>@forelse($rows as $row)<tr><th scope="row">{{ $row->name }}</th><td>{{ $row->sold }}</td><td>{{ $usd($row->revenue) }}</td><td>{{ $usd($row->discount) }}</td><td>{{ $usd($row->refund) }}</td><td>{{ $usd($row->cost) }}</td>
<td>{{ $row->covered ? $usd($row->gross) : '—' }}</td><td>{{ $row->percent===null ? '—' : $row->percent.' %' }}</td><td>{{ $row->covered ? $usd($row->contribution) : '—' }}</td>
<td>{{ !$row->covered ? $row->class : ($row->gross<0 ? 'Pérdida bruta' : ($row->gross>0 ? 'Utilidad bruta positiva' : 'Sin utilidad bruta')) }}</td></tr>
@empty<tr><td colspan="10">Sin productos para esta selección.</td></tr>@endforelse</tbody></table></div>
<p>Los ingresos excluyen impuesto y participación del consignante. Ya incluyen descuentos y devoluciones. Los reembolsos muestran el importe devuelto al cliente, incluido su impuesto. La contribución directa trata el costo cubierto de la línea como variable y deduce la merma atribuida a devoluciones. Las comisiones del adquirente se registran por liquidación, sin imputación por producto. El costo parcial queda identificado como base insuficiente.</p>
@if($documents)
<details><summary>Operaciones del producto seleccionado</summary>
@foreach($documents as $document)<p>{{ $document->posted_on }} · {{ $document->return_id ? 'Devolución #'.$document->return_id : 'Venta #'.$document->sale_id }} · Ingreso {{ $usd($document->revenue) }} · Costo {{ $usd($document->cost) }}
@can('posInspect',$case)<a href="{{ route('pos.ticket',[$case,$document->sale_id]) }}">Comprobante de venta</a>@endcan
@can('bookRead',$case)<a href="{{ route('entries.show',[$case,$document->entry_id]) }}">Asiento {{ $document->entry_id }}</a>@endcan</p>@endforeach
@include('layouts.pagination',['items'=>$documents])</details>@endif
@if($rows->contains(fn($row)=>$row->covered && $row->gross<0))<p><strong>Hay productos con pérdida bruta.</strong> Consulta sus operaciones para identificar si se debe al costo, al descuento o a una devolución de otro período.</p>@endif
<p>Diferencia mayor menos detalle de productos, antes de filtros · ventas {{ $usd($gap) }} · costo {{ $usd($costGap) }}.</p>
</section>

<section id="menu"><h2>Ingeniería de menú</h2>
<p>La popularidad alta empieza en el 70 % de la cuota uniforme de la categoría. La contribución unitaria alta empieza en la contribución total dividida entre las unidades netas de productos evaluables. En la cuota uniforme se incluyen los artículos sin ventas. Se excluyen los de costo parcial o actividad sin base positiva. La igualdad pertenece al grupo alto. Se requieren dos productos con ventas netas positivas y costos cubiertos.</p>
@if($analysis['average']!==null)<p>Umbral de popularidad {{ $analysis['threshold'] }} % · Contribución por unidad {{ $analysis['average'] }} USD.</p>@else<p>Información insuficiente para clasificar esta selección.</p>@endif
<div class="mg-matrix">@foreach(['Enigmas'=>'Baja popularidad · Alta contribución','Estrellas'=>'Alta popularidad · Alta contribución','Perros'=>'Baja popularidad · Baja contribución','Caballos de batalla'=>'Alta popularidad · Baja contribución'] as $group=>$axes)
<article class="panel"><small>{{ $axes }}</small><h3>{{ $group }}</h3>@forelse($rows->where('class',$group) as $product)<p><strong>{{ $product->name }}</strong> · {{ $product->share }} % de unidades · {{ $product->perUnit }} USD/unidad</p>@empty<p>Sin productos clasificados</p>@endforelse<p>{{ $recommendations[$group] }}</p></article>@endforeach</div>
<p>Sin ventas: {{ $rows->where('class','Sin ventas')->pluck('name')->join(', ') ?: 'Ninguno' }}. Base insuficiente: {{ $rows->where('class','Base insuficiente')->pluck('name')->join(', ') ?: 'Ninguno' }}.</p>
</section>

<section class="panel" id="equilibrio"><h2>Punto de equilibrio y simulador</h2>
<p>Estimación del negocio completo con mezcla histórica constante. Se modelan como variables el costo de ventas, la pérdida anormal, las comisiones de adquirente y la parte de otros gastos que indiques. El resto se trata como fijo. Verifica estos supuestos cuando un costo de producción incluya cargos fijos.</p>
<form method="get" action="{{ route('management.index',$case) }}#equilibrio" class="form-row">
@foreach(['period'=>$period->id,'family'=>request('family'),'item'=>request('item')] as $field=>$value)<input type="hidden" name="{{ $field }}" value="{{ $value }}">@endforeach
@foreach(['price'=>'Cambio de precios (%)','cost'=>'Cambio de costo variable (%)','volume'=>'Cambio de volumen (%)'] as $field=>$label)
<label>{{ $label }}<input type="number" min="-100" max="500" step=".01" name="{{ $field }}" value="{{ request($field,0) }}"></label>@endforeach
<label>Parte variable de otros gastos (USD)<input type="number" min="0" step=".01" name="mixed" value="{{ request('mixed',0) }}"></label>
<label>Costo fijo del escenario (USD, opcional)<input type="number" min="0" max="999999999" step=".01" name="fixed_estimate" placeholder="Usar base del período" value="{{ request('fixed_estimate') }}"></label>
<button class="btn btn-primary">Simular</button></form>
<p>Gastos a distribuir {{ $usd($pool) }} · Base fija estimada {{ $usd($baseFixed) }} · Fijo del escenario {{ $usd($fixed) }} · Base variable estimada {{ $usd($variable) }}.</p>
@isset($scenario['unitMargin'])<p>Contribución ponderada estimada {{ $scenario['unitMargin'] }} USD/unidad · Razón sobre ventas {{ $scenario['ratio']===null ? 'Sin base' : $scenario['ratio'].' %' }}.</p>@endisset
<p><strong>{{ $scenario['status'] }}</strong>@if($scenario['money']!==null) · {{ bcdiv($scenario['money'],'100',2) }} USD · {{ $scenario['units'] }} unidades equivalentes de la mezcla.@endif</p>
@if($scenario['points'])
@php($max=max(1,...array_map(fn($p)=>max($p['income'],$p['total'],abs($p['result'])),$scenario['points'])))
<figure><figcaption>Ingresos, costos totales y resultado por volumen simulado · USD</figcaption>
@foreach($scenario['points'] as $point)<h3>{{ $point['label'] }} · {{ $point['units'] }} unidades</h3>
@foreach(['income'=>'Ingresos','total'=>'Costos totales','result'=>$point['result']<0?'Pérdida':'Ganancia'] as $key=>$label)
<div class="mg-bar"><span>{{ $label }}</span><meter aria-label="{{ $label }} en valor absoluto" min="0" max="{{ $max }}" value="{{ abs($point[$key]) }}"></meter><span>{{ $usd($point[$key]) }}</span></div>@endforeach
@endforeach</figure>@endif</section>

<section id="origen" class="panel"><h2>Origen de los indicadores</h2>
<p>El mayor agrupa los asientos publicados por cuenta. Los productos usan las líneas de venta, sus costos registrados y los asientos de devoluciones de este período. Caja y bancos corresponden a 1101 y 1102. Cartera corresponde a 1103 y 2101.</p>
@can('bookRead',$case)<a href="{{ route('periods.show',[$case,$period]) }}">Consultar libro del período</a>@endcan
<a href="{{ route('stock.index',$case) }}">Inventario y trazabilidad</a>
@if($entries)
@foreach($entries as $entry)<p>{{ $entry->posted_on->format('d/m/Y') }} · Asiento {{ $entry->number }} · {{ $entry->description }}
@can('bookRead',$case)<a href="{{ route('entries.show',[$case,$entry]) }}">Consultar asiento {{ $entry->number }}</a>@endcan</p>@endforeach
@include('layouts.pagination',['items'=>$entries])
@endif
</section></div>
@endif
@endsection
