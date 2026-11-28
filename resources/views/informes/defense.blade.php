<!doctype html>
<html lang="es-SV"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="theme-color" content="#f7f7f1"><title>Happy Day · Defensa</title>@include('layouts.theme-head')@vite(['resources/css/happy-day.css','resources/js/happy-day.js'])</head>
<body><main id="main" class="standalone">
<header class="page-head"><div><p class="eyebrow">HAPPY DAY · CAFETERÍA</p><h1>Decisión de inversión</h1><p>Corrida #{{ $data['run'] }} · {{ $data['scope']==='demo' ? 'Demostración académica' : 'Expediente de empresa' }}</p></div><div class="actions"><span class="badge badge-neutral">Modo defensa</span><x-theme-toggle /></div></header>
<section class="panel"><h2>{{ $data['state'] }}</h2><p>{{ $data['criterion'] ?? 'Criterio de la evaluación' }}. @if(isset($data['reference'],$data['alternatives'][$data['reference']])) Referencia · {{ $data['alternatives'][$data['reference']]['name'] }}. @endif</p><div class="totals"><span>Horizonte <strong>{{ $data['years'] }} años</strong></span><span>TMAR real <strong>{{ number_format($data['rate']*100,2) }} %</strong></span><span>Perspectiva <strong>{{ $data['perspective']==='cash' ? 'Caja' : 'Económica' }}</strong></span></div>
<div class="table-wrap">@include('informes.summary-table')</div>
@if($data['winner'])<p class="form-section">{{ $data['alternatives'][$data['winner']]['name'] }}</p>@endif</section>
<section class="panel"><h2>Cómo se obtiene la recomendación</h2><ol><li>Conciliar el periodo contable y medir costo y merma por lote.</li><li>Confirmar servicio, carga útil, energía, espacio y disponibilidad de caja.</li><li>Comparar los flujos desde el año cero y cotejar la memoria independiente.</li></ol>
@foreach($data['alternatives'] as $code=>$row)@if($row['missing'])<details><summary>{{ $code }} · Datos pendientes</summary><p>{{ implode(' · ',$row['missing']) }}</p></details>@endif @endforeach
</section><p class="meta">Motor {{ $data['engine'] }} · Huella {{ $data['fingerprint'] }}</p></main></body></html>

