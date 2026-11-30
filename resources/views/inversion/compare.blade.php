@extends('layouts.app')
@section('title','Inversiones')
@section('content')
<header class="page-head"><div class="hd-investment-heading"><h1>Inversiones</h1><p>Compara el desembolso, el ahorro necesario y las condiciones de cada opción.</p></div>
<a class="btn btn-primary" href="{{ route('investment.index',[$case,'decision'=>$selected?->scenarioVersion?->decision_id]) }}"><x-icon name="sliders-horizontal" /> Preparar decisión</a></header>
@if(!$selected)
<section class="panel empty"><h2>Empieza por una decisión</h2><p>Define el servicio, agrega las opciones y elige la referencia para calcular.</p><a class="btn btn-primary form-section" href="{{ route('investment.index',$case) }}">Preparar decisión</a></section>
@else
@php
$scenario=$selected->scenarioVersion;
$snapshot=$scenario->snapshot;
$summary=$selected->comparison;
$codes=$snapshot['order'] ?? collect($snapshot['alternatives'])->sortBy('id')->keys()->all();
$label=fn($code)=>$snapshot['alternatives'][$code]['name'] ?? $code;
$number=fn($v,$precision=2)=>$v===null ? 'Pendiente' : number_format((float)$v,$precision);
$currency=fn($v)=>$v===null ? 'Pendiente' : 'USD '.number_format((float)$v,2);
$criterion=$summary['criterion'] ?? 'vpn_before';
$criterionLabel=$summary['criterionLabel'] ?? \App\Models\InvestmentDecision::criteria()[$criterion];
$reference=$summary['reference'] ?? ($snapshot['decisionInfo']['reference_code'] ?? ($codes[0] ?? null));
$focus=$summary['winner'] ?? ($summary['partialWinner'] ?? array_key_first($summary['ready'])) ?? ($codes[0] ?? null);
$focusScore=$indicators->get($focus)?->data;
$basisDeltas=collect($summary['deltas'])->where('base',$reference);
$firstDelta=$basisDeltas->firstWhere('target',$focus);
$metricFor=fn($score)=>match($criterion){'cost'=>$score['cost']['caue'] ?? $score['before']['caue'] ?? null,'vpn_after'=>$score['after']['vpn'] ?? null,default=>$score['before']['vpn'] ?? null};
$graphLabel=match($criterion){'cost'=>'Costo anual equivalente','vpn_after'=>'VPN después de impuestos',default=>'VPN antes de impuestos'};
$state=$summary['state'];
$periodCurrent=$scenario->period;
$stale=$periodCurrent && ($periodCurrent->review_required || $periodCurrent->status!=='closed' || $periodCurrent->revision!==$scenario->period_revision);
$pendingNames=array_map($label,$summary['pending']);
$focusThreshold=$firstDelta['monthly'] ?? ($criterion==='vpn_after' ? ($focusScore['cost']['monthly_threshold_after'] ?? $focusScore['after']['monthly_threshold'] ?? null) : ($focusScore['cost']['monthly_threshold'] ?? $focusScore['before']['monthly_threshold'] ?? null));
@endphp
<div class="actions action-line hd-scenarios" aria-label="Evaluaciones guardadas">
@php $repeatedNames=$runs->countBy(fn($run)=>$run->scenarioVersion->name); @endphp
@foreach($runs->take(6) as $run)
<a class="btn {{ $run->id===$selected->id ? 'btn-primary' : 'btn-secondary' }}" href="{{ route('investment.compare',[$case,$run]) }}" @if($run->id===$selected->id) aria-current="page" @endif>{{ $run->scenarioVersion->name }}@if($repeatedNames[$run->scenarioVersion->name]>1) · #{{ $run->id }}@endif</a>
@endforeach
@if($runs->count()>6)<details><summary>Más evaluaciones</summary>@foreach($runs->skip(6) as $run)<p><a href="{{ route('investment.compare',[$case,$run]) }}">{{ $run->scenarioVersion->name }} · #{{ $run->id }}</a></p>@endforeach</details>@endif
</div>
@if($stale)
<div class="notice notice-info" role="status"><x-icon name="info" /><div><strong>Revisión anterior del periodo</strong><p>Esta evaluación conserva sus cifras. Usa un cierre vigente para preparar una evaluación actualizada.</p><a href="{{ route('periods.show',[$case,$periodCurrent]) }}">Revisar periodo</a></div></div>
@endif
<div class="hd-inv-hero hd-inv-update">
<section class="hd-scenario"><small>{{ $snapshot['decisionInfo']['title'] ?? $snapshot['company']['decision'] }}</small><h2>{{ $scenario->name }}</h2>
<p>{{ $scenario->years }} años · TMAR real {{ $number($scenario->rate*100) }} % · {{ $scenario->perspective==='cash' ? 'Caja' : 'Económica' }}</p>
<p><strong>Referencia</strong> · {{ $label($reference) }}</p>
@if($original)<a class="hd-shift-link" href="{{ route('investment.compare',[$case,$original]) }}">Ver la corrida original #{{ $original->id }}</a>@endif</section>
<section class="panel"><div class="group-title"><h2>{{ $state }}</h2><x-status value="preliminary" /></div>
<p><strong>{{ $criterionLabel }}</strong></p>
@if($summary['winner'])<p>Entre las opciones que cumplen el servicio, conviene <strong>{{ $label($summary['winner']) }}</strong>.</p>
@elseif($summary['pending'] && $focus)<p>Con los datos disponibles lidera <strong>{{ $label($focus) }}</strong>. Falta resolver {{ implode(', ',$pendingNames) }}.</p>
@elseif(count($summary['ties'])>1)<p>Comparten el primer lugar {{ implode(', ',array_map($label,$summary['ties'])) }}.</p>
@else<p>Revisa el servicio y la viabilidad de las opciones.</p>@endif
<p class="meta">{{ $criterion==='cost' ? 'El costo anual permite comparar solo opciones de servicio equivalente.' : 'Comprueba cuánto cambia el resultado si varían la merma o la tarifa de energía.' }}</p></section>
</div>
@if($approval)
<section class="panel"><h2>Decisión de gerencia</h2><p>{{ ['approve'=>'Aprobada','hold'=>'Pospuesta','reject'=>'Rechazada'][$approval->decision] }} · {{ $label($approval->alternative) }} · {{ $approval->created_at }}</p><p>{{ $approval->reason }}</p></section>
@else
@can('posManage',$case)
<details class="panel"><summary>Registrar decisión de gerencia</summary>
<form method="post" action="{{ route('investment.approve',[$case,$selected]) }}" class="form-row" data-busy>@csrf
<label>Opción<select name="alternative">@foreach($codes as $code)<option value="{{ $code }}" @selected($code===$focus)>{{ $label($code) }}</option>@endforeach</select></label>
<label>Decisión<select name="decision"><option value="hold">Posponer</option><option value="approve">Aprobar</option><option value="reject">Rechazar</option></select></label>
<label>Motivo<input name="reason" required minlength="10" maxlength="1000"></label><button class="btn btn-secondary">Guardar decisión de gerencia</button>
</form></details>
@endcan
@endif
<div class="hd-state-grid" aria-label="Magnitudes para decidir">
<a href="#opciones"><small>¿Cuánto necesito al inicio?</small><strong>{{ $currency($focusScore['breakdown']['initial'] ?? null) }}</strong><span>{{ $focus ? $label($focus) : 'Inversión y capital de trabajo' }}</span></a>
<a href="#opciones"><small>¿Cuánto debo ahorrar al mes?</small><strong>{{ $currency($focusThreshold) }}</strong><span>{{ isset($firstDelta['monthly']) ? 'Para igualar la referencia' : 'Para cubrir el costo de la opción' }}</span></a>
<a href="#sensibilidad"><small>¿Qué puede cambiar la decisión?</small><strong>{{ $summary['pending'] ? 'Datos y factibilidad' : 'Merma y energía' }}</strong><span>Consultar fuentes y simular</span></a>
</div>

<section class="panel hd-comparison-table" id="opciones"><div class="group-title"><h2>Cuánto cuesta cada opción</h2><span class="meta">{{ $graphLabel }}</span></div>
<div class="table-wrap"><table class="sticky-first"><caption class="meta">Horizonte común · importes incrementales del escenario</caption><thead><tr><th scope="col">Alternativa</th><th class="num" scope="col">Inicio USD</th><th class="num" scope="col">Ahorro mínimo USD/mes</th><th class="num" scope="col">CAUE USD/año</th><th class="num" scope="col">VPN USD</th><th class="num" scope="col">VPN fiscal USD</th><th class="num" scope="col">TIR %</th><th class="num" scope="col">B/C</th></tr></thead><tbody>
@foreach($codes as $code)
@php
$option=$snapshot['alternatives'][$code]; $score=$indicators[$code]->data; $before=$score['before']; $cost=$score['cost'] ?? $before;
$initial=$score['breakdown']['initial'] ?? $score['breakdown']['investment'] ?? $option['reference_budget'];
$delta=$basisDeltas->firstWhere('target',$code);
$threshold=$delta['monthly'] ?? ($criterion==='vpn_after' ? ($score['cost']['monthly_threshold_after'] ?? $score['after']['monthly_threshold'] ?? null) : ($cost['monthly_threshold'] ?? null));
$savingsSource=$option['savings'] ?? [];
$avoidablePrice=$savingsSource['avoidable_price'] ?? null;
$thresholdKg=$threshold!==null && $avoidablePrice>0 && !empty($savingsSource['evidence']) ? $threshold/$avoidablePrice : null;
@endphp
<tr><th scope="row"><a href="#detalle-{{ $code }}">{{ $option['name'] }}</a>@if($code===$reference)<br><small class="muted">Referencia</small>@endif</th>
<td class="num">{{ $number($initial) }} @if($score['breakdown']['initial']===null && $initial!==null)<small>estimado</small>@elseif(($option['fields']['investment']['nature'] ?? '')==='estimated' && $initial!==null && $before===null)<small>estimado</small>@endif</td>
<td class="num">{{ $number($threshold) }} @if($thresholdKg!==null)<br><small title="Ahorro mínimo dividido por el costo evitable por kilogramo">{{ $number($thresholdKg,3) }} kg/mes</small>@endif</td><td class="num">{{ $number($cost['caue'] ?? null) }}</td>
<td class="num">{{ $number($before['vpn'] ?? null) }}</td><td class="num">{{ $number($score['after']['vpn'] ?? null) }}</td>
<td class="num" title="{{ $before['tir_status'] ?? '' }}">{{ $before===null ? 'Pendiente' : ($before['tir']===null ? 'Indeterminada' : $number($before['tir'])) }}</td>
<td class="num">{{ $before!==null && $before['bc']===null ? 'Sin costo comparable' : $number($before['bc'] ?? null,3) }}</td></tr>
@endforeach
</tbody></table></div>
@if(collect($summary['deltas'])->contains(fn ($delta)=>array_filter($delta['incremental'] ?? [])!==[]))
<details><summary>TIR incremental y flujos diferenciales</summary>
<p>El flujo resta la opción de menor desembolso a la de mayor desembolso. Con flujo convencional, contrasta la TIR incremental con la TMAR. El ΔVPN permite interpretar el incremento incluso si la TIR es indeterminada.</p>
@foreach($summary['deltas'] as $delta)
@foreach(['before'=>'Antes de impuesto','after'=>'Después de impuesto'] as $basis=>$title)
@continue(!($increment=$delta['incremental'][$basis] ?? null))
@php [$higher,$lower]=$increment['direction']===1 ? [$delta['target'],$delta['base']] : [$delta['base'],$delta['target']]; @endphp
<details><summary>{{ $label($higher) }} − {{ $label($lower) }} · {{ $title }}</summary>
<p>ΔVPN USD {{ $number($increment['vpn']) }} · TIR incremental {{ $increment['tir']===null ? $increment['status'] : $number($increment['tir']).' %' }} · TMAR {{ $number($increment['tmar']) }} %</p>
<div class="table-wrap"><table><thead><tr><th scope="col">Año</th><th class="num" scope="col">Flujo diferencial USD</th></tr></thead><tbody>
@foreach($increment['flows'] as $year=>$flow)<tr><th scope="row">{{ $year }}</th><td class="num">{{ $number($flow) }}</td></tr>@endforeach
</tbody></table></div></details>
@endforeach
@endforeach
</details>
@endif
@if($basisDeltas->isNotEmpty())
<details><summary>Ver diferencias frente a {{ $label($reference) }}</summary><div class="table-wrap"><table><thead><tr><th scope="col">Opción</th><th class="num" scope="col">Desembolso adicional USD</th><th class="num" scope="col">{{ $criterion==='cost' ? 'Diferencia de costo anual USD' : 'ΔVPN USD' }}</th><th class="num" scope="col">Ahorro mensual para igualar</th></tr></thead><tbody>
@foreach($basisDeltas as $delta)
<tr><th scope="row">{{ $label($delta['target']) }}</th><td class="num">{{ $number($delta['initial']) }}</td><td class="num">{{ $number($delta['difference']) }}</td><td class="num">{{ $number($delta['monthly'] ?? null) }}</td></tr>
@endforeach</tbody></table></div></details>
@endif
</section>

<div class="grid-2" id="sensibilidad">
<section class="panel"><h2>{{ $graphLabel }}</h2><p class="muted">USD {{ $criterion==='cost' ? 'por año' : 'a valor de hoy' }} · {{ $scenario->name }}</p>
@if($summary['ready'])
<x-mini-chart :title="$graphLabel" :labels="array_map($label,$codes)" :series="$graphSeries" :units="$criterion==='cost' ? 'USD/año' : 'USD'" />
@else<p class="empty">La gráfica aparece cuando al menos una opción tiene datos para este criterio.</p>@endif
</section>
@can('evaluate',$case)
<section class="panel"><h2>Prueba un cambio</h2><p class="muted">Elige cuánto variar el ahorro, la tarifa o el desembolso. Podrás comparar con el escenario de origen.</p>
<form method="post" action="{{ route('investment.sensitivity',[$case,$selected]) }}" class="form-stack form-section" data-busy>@csrf
<label>Nombre del escenario<input name="name" value="{{ old('name','Merma evitada 20 % menor') }}" required maxlength="100"></label>
<div class="form-row">@foreach(['benefit_change'=>['Ahorro esperado %',-20],'tariff_change'=>['Tarifa eléctrica %',0],'investment_change'=>['Inversión inicial %',0]] as $name=>[$labelText,$default])
<label>{{ $labelText }}<input type="number" step="any" min="-100" max="300" name="{{ $name }}" value="{{ old($name,$default) }}"></label>@endforeach</div>
<button class="btn btn-primary"><x-icon name="flask-conical" /> Recalcular sensibilidad</button></form></section>
@endcan
</div>

<section class="panel"><h2>Cálculo y respaldo</h2><div class="actions">
<a class="btn btn-secondary" href="{{ route('reports.index',[$case,'run'=>$selected->id]) }}">Abrir informes</a><a class="btn btn-secondary" href="{{ route('reports.defense',[$case,$selected]) }}">Modo defensa</a>
@if($snapshot['periodCost'] ?? null)<a class="btn btn-secondary" href="{{ route('periods.cost',[$case,$scenario->period_id]) }}">Ver costo del periodo</a>@endif</div>
<details><summary>TMAR y factores de equivalencia</summary>
@php $factors=$indicators->first()->data['factors']; @endphp
<div class="form-row">@foreach(['fp'=>'F/P','pf'=>'P/F','pa'=>'P/A','ap'=>'A/P','fa'=>'F/A','af'=>'A/F'] as $key=>$symbol)<div class="datum">{{ $symbol }}<br><strong>{{ $number($factors[$key],8) }}</strong></div>@endforeach</div>
<p>Tasa real equivalente mensual {{ $number(100*expm1(log1p((float)$scenario->rate)/12),4) }} %.</p>
</details></section>
@foreach($codes as $code)
@php($visibleEvidence = array_fill_keys($files->modelKeys(), true))
@include('inversion.detail',['code'=>$code,'alt'=>$snapshot['alternatives'][$code],'score'=>$indicators[$code]->data,'rows'=>$annual->get($code,collect())])
@endforeach
@include('inversion.replacement')
@endif
@endsection

