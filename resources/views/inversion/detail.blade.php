<section class="panel" id="detalle-{{ $code }}">
<div class="group-title"><h2>{{ $alt['name'] }}</h2><span class="badge badge-neutral">Versión {{ $alt['version'] }}</span></div>
<p class="muted">{{ $alt['package'] }}</p>
@if(!empty($alt['savings']))
@php $method=$alt['savings']; @endphp
<p>
@if($method['method']==='monthly') Ahorro mensual capturado · USD {{ number_format((float)$method['monthly'],2) }}
@elseif($method['method']==='quantity') {{ $method['avoided_kg'] }} kg/mes × USD {{ $method['avoidable_price'] }}/kg = {{ $currency((float)$method['avoided_kg']*(float)$method['avoidable_price']) }}/mes
@else Ahorro todavía desconocido @endif
@if(isset($method['nature'])) · <x-status :value="$method['nature']" /> · {{ $method['period'] }} · {{ $method['origin'] }} @endif
@if(isset($visibleEvidence[$method['evidence']['id'] ?? 0])) · <a href="{{ route('evidence.download',[$case,$method['evidence']['id']]) }}">Ver respaldo</a>@endif
@if(isset($visibleEvidence[$method['corroborating_evidence']['id'] ?? 0])) · <a href="{{ route('evidence.download',[$case,$method['corroborating_evidence']['id']]) }}">Ver segundo respaldo</a>@endif
</p>
@endif
@if(($score['cost'] ?? null) && !$score['before'])
<div class="totals"><span>Costo anual equivalente <strong>{{ $currency($score['cost']['caue']) }}</strong></span><span>Ahorro mensual mínimo <strong>{{ $currency($score['cost']['monthly_threshold']) }}</strong></span></div>
@endif
@if(!empty($score['terminal']))
<p class="meta">Precio neto de salida {{ $currency($score['terminal']['net']) }} · valor fiscal en libros {{ $currency($score['terminal']['book']) }} · impuesto terminal {{ $currency($score['terminal']['tax']) }}. @if($score['terminal']['academic']) Hipótesis académica de retiro sin impuesto terminal. @endif</p>
@endif
@php
$composition=collect(['Electricidad'=>'electricity','Mantenimiento'=>'maintenance','Insumos'=>'supplies','Trabajo'=>'work','Oportunidad'=>'opportunity'])
    ->map(fn($key)=>$score['breakdown'][$key] ?? null)->filter(fn($v)=>$v!==null && (float)$v!==0.);
@endphp
@if($composition->isNotEmpty())<details><summary>Ver composición del costo anual</summary>
<x-mini-chart title="Composición del costo anual" :labels="$composition->keys()->all()" :series="[['label'=>'Costo','values'=>$composition->values()->all()]]" units="USD/año" />
</details>@endif
@if($score['missing'])
<details open><summary>Datos pendientes y cálculos afectados</summary>
<ul>@foreach($score['missing'] as $missing)<li><strong>{{ $missing['label'] }}</strong> · {{ $missing['dependency'] }}</li>@endforeach</ul></details>
@endif
@if($score['before'])
<div class="totals"><span>Ahorro esperado <strong>{{ $currency($score['breakdown']['benefit']) }}</strong>/año</span><span>Electricidad <strong>{{ $currency($score['breakdown']['electricity']) }}</strong>/año</span><span>Costos operativos <strong>{{ $currency($score['breakdown']['annual_cost']) }}</strong>/año</span><span>Valor anual neto <strong>{{ $currency($score['before']['annual_net']) }}</strong></span></div>
@if(!($alt['zero_baseline'] ?? false))
<p class="meta">@if($score['breakdown']['portion_cost']===null) El costo bajo esta alternativa requiere el costo anual base y las porciones aptas anuales comparables. @else Costo del proceso bajo esta alternativa {{ $currency($score['breakdown']['portion_cost']) }} por porción. @endif</p>
@endif
@if($score['breakdown']['measurement'])<p>Merma de línea base {{ $number(100*$score['breakdown']['measurement']['baseline']) }} % · piloto {{ $number(100*$score['breakdown']['measurement']['pilot']) }} %.</p>@endif
<details><summary>Ver flujo anual y cálculo de indicadores</summary>
<div class="table-wrap"><table><thead><tr><th scope="col">Año</th><th class="num" scope="col">Beneficio USD</th><th class="num" scope="col">Costo USD</th><th class="num" scope="col">Flujo neto USD</th><th class="num" scope="col">P/F</th><th class="num" scope="col">Valor presente USD</th><th class="num" scope="col">Base fiscal USD</th><th class="num" scope="col">Impuesto USD</th><th class="num" scope="col">Flujo fiscal USD</th></tr></thead><tbody>
@foreach($rows as $row)
@php $v=$row->data; @endphp
<tr><th scope="row">{{ $v['year'] }}</th>@foreach(['benefits','cost','net','factor','present','taxable','tax','after_net'] as $col)<td class="num">{{ $v[$col]===null ? '—' : $number($v[$col],$col==='factor' ? 8 : 2) }}</td>@endforeach</tr>
@endforeach
</tbody></table></div>
<div class="form-section"><p>VPN = Σ flujo neto × P/F = <strong>{{ $currency($score['before']['vpn']) }}</strong>.</p>
<p>CAUE = (VP costos {{ $currency($score['before']['vp_cost']) }} − VP rescate/recuperación {{ $currency($score['before']['vp_salvage']) }}) × A/P {{ $number($score['factors']['ap'],8) }} = <strong>{{ $currency($score['before']['caue']) }}/año</strong>.</p>
<p>B/C = VP beneficios {{ $currency($score['before']['vp_benefits']) }} ÷ VP costos {{ $currency($score['before']['vp_cost']) }} = <strong>{{ $score['before']['bc']===null ? 'Sin costo comparable' : $number($score['before']['bc'],3) }}</strong>.</p>
<p>TIR: {{ $score['before']['tir_status'] }} @if($score['before']['tir']!==null) · {{ $number($score['before']['tir'],4) }} % · residual {{ $number($score['before']['tir_trace']['residual'],8) }} @endif.</p></div>
@if($score['after'])<p class="meta form-section">Simulación de impuesto al {{ $number($scenario->tax_rate*100) }} % sobre base positiva. VPN {{ $currency($score['after']['vpn']) }} · TIR {{ $number($score['after']['tir']) }} % · CAUE {{ $currency($score['after']['caue']) }}/año · B/C {{ $number($score['after']['bc'],3) }}. El retiro requiere una política fiscal validada para incorporar un impuesto terminal.</p>
@elseif(!($alt['zero_baseline'] ?? false))<p class="meta form-section">Flujo fiscal pendiente de tasa, base capitalizable, residual o vida de depreciación fiscal.</p>@endif
</details>
@endif
@if(!empty($alt['assets']))
<details><summary>Desglose de partidas y depreciación individual</summary>
@foreach($alt['assets'] as $asset)<div class="datum"><strong>{{ $asset['name'] }}</strong> · {{ \App\Models\Asset::classifications()[$asset['classification']] }} · {{ $currency($asset['cost']) }}<p>{{ $asset['policy'] }}
@foreach(['evidence','corroborating_evidence'] as $key)
@if(isset($visibleEvidence[$asset[$key]['id'] ?? 0])) · <a href="{{ route('evidence.download',[$case,$asset[$key]['id']]) }}">Anexo {{ $asset[$key]['id'] }}</a>@endif
@endforeach
</p></div>@endforeach
@foreach(['straight'=>'Línea recta','digits'=>'Suma de dígitos'] as $method=>$label)
@foreach($score['assetSchedules'][$method]['schedules'] ?? [] as $series)
<div class="table-wrap"><table><caption>{{ $series['name'] }} · {{ $label }}</caption>
<thead><tr><th scope="col">Año</th><th scope="col">Libro inicial</th><th scope="col">Cuota</th><th scope="col">Acumulada</th><th scope="col">Libro final</th></tr></thead>
<tbody>@foreach($series['rows'] as $row)<tr><th scope="row">{{ $row['year'] }}</th>@foreach(['opening','depreciation','accumulated','closing'] as $key)<td class="num">{{ $number($row[$key]) }}</td>@endforeach</tr>@endforeach</tbody>
</table></div>@endforeach @endforeach
</details>
@endif
@if($score['straight'])
<details><summary>Depreciación por dos métodos</summary>
<div class="table-wrap"><table><thead><tr><th scope="col">Método</th><th scope="col">Año</th><th class="num" scope="col">Libro inicial USD</th><th class="num" scope="col">Cuota USD</th><th class="num" scope="col">Acumulada USD</th><th class="num" scope="col">Libro final USD</th></tr></thead><tbody>
@foreach(['straight'=>'Línea recta','digits'=>'Suma de dígitos'] as $key=>$label)@foreach($score[$key] as $v)
<tr><th scope="row">{{ $label }}</th><td>{{ $v['year'] }}</td>@foreach(['opening','depreciation','accumulated','closing'] as $col)<td class="num">{{ $number($v[$col]) }}</td>@endforeach</tr>
@endforeach @endforeach
</tbody></table></div></details>
@endif
<details><summary>Factibilidad y fuentes de esta versión</summary>
<div class="table-wrap"><table><thead><tr><th scope="col">Criterio</th><th scope="col">Estado</th><th scope="col">Respaldo</th></tr></thead><tbody>
@foreach(\App\Models\Alternative::criteria() as $key=>$label)
@php $check=$alt['checks'][$key] ?? null; @endphp
<tr><th scope="row">{{ $label }}</th><td><x-status :value="$check['state'] ?? 'pending'" /></td><td>{{ $check['note'] ?? 'Por documentar' }} @if(isset($visibleEvidence[$check['evidence']['id'] ?? 0])) · Anexo {{ $check['evidence']['id'] }}@endif</td></tr>
@endforeach
</tbody></table></div>
@if($alt['batch'])
<p class="form-section"><a href="{{ route('costs.show',[$case,$alt['batch']['id']]) }}">Revisar el lote {{ $alt['batch']['code'] }}</a> · Costo capturado en esta corrida {{ $currency($alt['batch']['unit']) }} por porción.</p>
@endif
<p class="form-section"><a href="{{ route('evidence.index',$case) }}">Consultar la TMAR, el impuesto y los respaldos generales</a></p>
@foreach($alt['fields'] as $datum)
@if(isset($datum['ledger']))
@php $trace=$datum['ledger']; @endphp
<details><summary>{{ $datum['label'] }} · origen en mayor</summary>
<p>Aplicado al flujo: {{ $trace['value'] ?? 'Pendiente' }} {{ $datum['unit'] }}. El cálculo toma el saldo neto del período y aplica el factor de atribución indicado.</p>
@can('bookRead',$case)
<p>Cuenta {{ $trace['account_code'] ?? 'sin movimientos publicados' }} · período #{{ $trace['period_id'] ?? 'pendiente' }} · revisión {{ $trace['period_revision'] ?? 'pendiente' }} · USD {{ $trace['net'] }} × {{ $trace['factor'] }}.</p>
@foreach($trace['lines'] as $line)<p><a href="{{ route('entries.show',[$case,$line['entry_id']]) }}">Asiento #{{ $line['entry_id'] }}</a> · Línea #{{ $line['line_id'] }} · USD {{ $line['amount'] }}
@if(isset($visibleEvidence[$line['evidence_id']])) · <a href="{{ route('evidence.download',[$case,$line['evidence_id']]) }}">Anexo {{ $line['evidence_id'] }}</a> @endif</p>@endforeach
@endcan
</details>
@endif
@if($datum['value']!==null)
<div class="datum"><strong>{{ $datum['label'] }}</strong> · {{ $datum['value'] }} {{ $datum['unit'] }} · V{{ $datum['version'] }} <x-status :value="$datum['supported'] ? 'verified' : $datum['nature']" />
@if($datum['note'])<p class="meta">{{ $datum['note'] }}</p>@endif
@forelse(array_filter($datum['sources'],fn ($file) => isset($visibleEvidence[$file['id']])) as $file)
<p class="meta">Anexo {{ $file['id'] }} · {{ $file['origin'] }} · {{ $file['locator'] }} · <a href="{{ route('evidence.download',[$case,$file['id']]) }}">Descargar</a></p>
@empty<p class="meta">Respaldo pendiente.</p>@endforelse
</div>
@endif
@endforeach
</details>
</section>

