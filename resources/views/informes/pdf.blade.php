<!doctype html><html lang="es-SV"><head><meta charset="utf-8"><style>
@page{margin:43px 48px 45px}body{font:10pt DejaVu Sans,sans-serif;color:#20362c}h1,h2,h3{font-family:DejaVu Serif,serif;color:#124736}h1{font-size:31px;margin-top:60px}h2{font-size:19px}h3{font-size:13px}p,li{line-height:1.5}table{font-size:9pt;width:100%;border-collapse:collapse;margin:8px 0 15px}thead{display:table-header-group;background:#e8f0e4}th,td{text-align:left;padding:5px 4px;border-bottom:1px solid #dce4db;vertical-align:top}tr{page-break-inside:avoid}.num{text-align:right}.meta{font-size:8px;word-wrap:break-word}.break{page-break-before:always}.band{padding:12px;background:#e7efe3}.summary{font-size:13px}
</style></head><body>
@php
$source=$data['source'];$settings=$source['settings'];
$codes=$source['order'] ?? collect($source['alternatives'])->sortBy('id')->keys()->all();
$ref=$data['comparison']['reference'] ?? ($codes[0] ?? null);
$optionName=fn($code)=>$source['alternatives'][$code]['name'] ?? $code;
$money=fn($value)=>$value===null ? 'Pendiente' : number_format((float)$value,2);
@endphp
<p>UNIVERSIDAD DE EL SALVADOR · FACULTAD MULTIDISCIPLINARIA ORIENTAL</p>
<h1>Evaluación de inversión con base contable</h1>
<h2>{{ $source['company']['company'] }}</h2>
<p class="summary">{{ $source['company']['decision'] }}</p>
<p class="band">{{ $report->state==='verified' ? 'Expediente verificado' : 'Informe preliminar' }} · {{ $source['company']['scope']==='demo' ? 'Demostración académica' : 'Expediente real' }}</p>
<p>Informe #{{ $report->id }} · Corrida #{{ $data['run'] }} · Motor {{ $data['engine'] }} · {{ $report->created_at->format('d/m/Y') }}</p>
<p class="meta">Huella de la corrida {{ $data['run_hash'] }}<br>Huella del informe {{ $report->fingerprint }}</p>
<h2>Contenido</h2><ol><li>Empresa, problema y método</li><li>Base contable y costos</li><li>Proyección y comparación económica</li><li>Contraste independiente y recomendación</li><li>Manual breve e índice de anexos</li></ol>
<div class="break"></div><h2>1. Empresa, problema y método</h2><p>{{ $source['company']['activity'] }}.</p><p>{{ $source['company']['process'] }}</p>
<p>Las opciones se comparan para el mismo servicio y horizonte. La partida doble documenta los hechos del periodo y el costeo permite justificar los importes usados. Se descuentan flujos incrementales en USD constantes al cierre de cada año.</p>
<h3>Equipo y responsables</h3>
@forelse($source['company']['team'] ?? [] as $member)<p>{{ $member['name'] }} · {{ $member['major'] ?? 'Carrera pendiente' }} · {{ $member['duty'] ?? 'Responsabilidad pendiente' }}</p>@empty<p>Ficha del equipo pendiente.</p>@endforelse
<h2>2. Base contable y costos</h2>
@if($source['accounting'])
@php $book=$source['accounting']; @endphp
<p>{{ ucfirst($book['period']) }} · Revisión {{ $book['revision'] }} · {{ $book['entries'] }} asientos publicados.</p>
<table><thead><tr><th scope="col">Concepto</th><th class="num" scope="col">USD</th></tr></thead><tbody>
@foreach(['income'=>'Ingresos','expenses'=>'Costos y gastos','result'=>'Resultado','assets'=>'Activo','liabilities'=>'Pasivo','equity'=>'Patrimonio','difference'=>'Diferencia de balance'] as $key=>$label)<tr><th scope="row">{{ $label }}</th><td class="num">{{ $money($book[$key]) }}</td></tr>@endforeach
@foreach(['opening'=>'Caja inicial','operation'=>'Flujo de operación','investment'=>'Flujo de inversión','finance'=>'Flujo de financiación','closing'=>'Caja final'] as $key=>$label)<tr><th scope="row">{{ $label }}</th><td class="num">{{ $money($book['cash'][$key]) }}</td></tr>@endforeach
</tbody></table>
@else<p>Base contable cerrada pendiente.</p>@endif
<h3>Costo de producción</h3>
@if($periodCost=$source['periodCost'] ?? null)
<p>{{ $periodCost['period'] }} · {{ $periodCost['origin'] }} · Costo unitario USD {{ $money($periodCost['result']['unit']) }}.</p>
<p>{{ $periodCost['result']['formula'] }} @if($periodCost['result']['missing']) Pendiente de {{ implode(', ',$periodCost['result']['missing']) }}. @endif</p>
@else<p>Consulta los costos y la procedencia de cada opción en el detalle de la evaluación.</p>@endif
@foreach($codes as $code)
@php $alternative=$source['alternatives'][$code]; @endphp
@if($alternative['batch'])
@php $lot=$alternative['batch']; @endphp
<p><strong>{{ $code }} · {{ $lot['code'] }}</strong>. Costo promedio USD {{ $money($lot['unit']) }}. Merma {{ $lot['loss_kg'] }} kg. Merma de almacenamiento {{ $lot['storage_kg'] }} kg.</p>
@endif
@endforeach
<div class="break"></div><h2>3. Proyección y comparación económica</h2>
<p><strong>{{ $data['comparison']['criterionLabel'] ?? 'Mayor VPN antes de impuestos' }}</strong> · Referencia {{ $optionName($ref) }}</p>
<p>{{ $settings['name'] }} · {{ $settings['years'] }} años · TMAR {{ $money($settings['rate']*100) }} % · Perspectiva {{ $settings['perspective']==='cash' ? 'caja' : 'económica' }}.</p>
@foreach(['before'=>'Antes de impuesto','after'=>'Después de impuesto'] as $basis=>$heading)
<h3>{{ $heading }}</h3>
<table><thead><tr><th scope="col">Alternativa</th><th class="num" scope="col">VPN USD</th><th class="num" scope="col">TIR %</th><th class="num" scope="col">CAUE USD/año</th><th class="num" scope="col">B/C</th></tr></thead><tbody>
@foreach($codes as $code)
@php $metrics=$data['indicators'][$code]; $scenarioMetrics=$metrics[$basis] ?? null; @endphp
<tr><th scope="row">{{ $optionName($code) }}</th>
@foreach(['vpn','tir','caue','bc'] as $metric)
@php
$value=$scenarioMetrics[$metric] ?? null;
if ($basis==='before' && $metric==='caue') $value ??= $metrics['cost']['caue'] ?? null;
@endphp
<td class="num">{{ $value!==null ? number_format($value,$metric==='bc' ? 3 : 2) : ($scenarioMetrics===null ? 'Pendiente' : 'Indeterminado') }}</td>
@endforeach
</tr>
@endforeach
</tbody></table>
@endforeach
<p>VPN = suma de flujos descontados con P/F. CAUE = costo presente neto anualizado con A/P. B/C = valor presente de beneficios dividido entre costos. TIR = tasa que lleva el VPN a cero cuando el flujo es convencional.</p>
<p>Cuando hay datos fiscales, la proyección aplica el impuesto capturado a la base operativa positiva y usa depreciación fiscal lineal. El tratamiento terminal requiere confirmación específica.</p>
@foreach($codes as $code)
@php $alternative=$source['alternatives'][$code]; $result=$data['indicators'][$code]; @endphp
@if($result['straight'] && !($alternative['zero_baseline'] ?? $code===$ref))<div class="break"></div>@endif
<h3>{{ $alternative['name'] }}</h3><p>{{ $alternative['package'] }}</p>
@if($cost=$result['cost'] ?? null)<p>CAUE USD {{ $money($cost['caue']) }} · Ahorro mensual para cubrir costos USD {{ $money($cost['monthly_threshold']) }}.</p>@endif
@if(($profile=$alternative['savings'] ?? null) && $profile['method']!=='unknown')
<p>{{ $profile['origin'] }} · {{ $profile['period'] }} · {{ $profile['formula'] ?? 'Ahorro mensual anualizado' }}.
@foreach(['evidence','corroborating_evidence'] as $key)
@if(isset($visibleEvidence[$profile[$key]['id'] ?? 0])) Anexo {{ $profile[$key]['id'] }}. @endif
@endforeach
</p>
@endif
@foreach($alternative['assets'] ?? [] as $asset)
<p>{{ $asset['name'] }} · USD {{ $money($asset['cost']) }}.
@foreach(['evidence','corroborating_evidence'] as $key)
@if(isset($visibleEvidence[$asset[$key]['id'] ?? 0])) Anexo {{ $asset[$key]['id'] }}. @endif
@endforeach
</p>
@endforeach
@if($retirement=$result['terminal'] ?? null)<p>Salida neta USD {{ $money($retirement['net']) }} · Valor fiscal USD {{ $money($retirement['book']) }} · Impuesto terminal USD {{ $money($retirement['tax']) }}. @if($retirement['academic']) Hipótesis académica. @endif</p>@endif
@if($result['missing'])<p>Datos pendientes: {{ implode(' · ',array_column($result['missing'],'label')) }}.</p>@endif
@if(isset($data['annual'][$code]))
<table><thead><tr><th scope="col">Año</th><th class="num" scope="col">Beneficio</th><th class="num" scope="col">Costo</th><th class="num" scope="col">Flujo</th><th class="num" scope="col">P/F</th><th class="num" scope="col">VP</th><th class="num" scope="col">Impuesto</th><th class="num" scope="col">Flujo fiscal</th></tr></thead><tbody>
@foreach($data['annual'][$code] as $row)<tr><th scope="row">{{ $row['year'] }}</th>@foreach(['benefits','cost','net','factor','present','tax','after_net'] as $key)<td class="num">{{ $row[$key]===null ? '—' : number_format((float)$row[$key],$key==='factor' ? 8 : 2) }}</td>@endforeach</tr>@endforeach
</tbody></table>
@endif
@if($result['straight'] && !($alternative['zero_baseline'] ?? $code===$ref))
<table><thead><tr><th scope="col">Cuadro</th><th scope="col">Año</th><th class="num" scope="col">Libro inicial</th><th class="num" scope="col">Cuota</th><th class="num" scope="col">Acumulada</th><th class="num" scope="col">Libro final</th></tr></thead><tbody>
@foreach(['straight'=>'Lineal','digits'=>'Dígitos'] as $key=>$label)@foreach($result[$key] as $row)<tr><th scope="row">{{ $label }}</th><td>{{ $row['year'] }}</td>@foreach(['opening','depreciation','accumulated','closing'] as $column)<td class="num">{{ $money($row[$column]) }}</td>@endforeach</tr>@endforeach @endforeach
</tbody></table>
@endif
@endforeach
@can('bookRead',$case)
<h3>Conciliación de costos con el mayor</h3>
@foreach($data['source']['alternatives'] as $code=>$alt)
@foreach($alt['fields'] as $datum)
@continue(!isset($datum['ledger']))
@php $trace=$datum['ledger']; @endphp
<p>{{ $optionName($code) }} · {{ $datum['label'] }} · Cuenta {{ $trace['account_code'] ?? 'sin movimientos' }} · revisión {{ $trace['period_revision'] ?? 'pendiente' }} · USD {{ $trace['net'] }} × {{ $trace['factor'] }} = {{ $trace['value'] ?? 'pendiente' }}.</p>
<p>@foreach($trace['lines'] as $line) Asiento #{{ $line['entry_id'] }} / línea #{{ $line['line_id'] }}@if(isset($visibleEvidence[$line['evidence_id']])) / Anexo {{ $line['evidence_id'] }}@endif · @endforeach</p>
@endforeach
@endforeach
@endcan
<div class="break"></div><h2>4. Contraste y recomendación</h2>
<p class="band">{{ $data['comparison']['state'] }}. @if($data['comparison']['winner']) Alternativa {{ $optionName($data['comparison']['winner']) }}. @endif</p>
@foreach($data['comparison']['deltas'] as $delta)<p>{{ $optionName($delta['target']) }} frente a {{ $optionName($delta['base']) }} · {{ ($data['comparison']['criterion'] ?? '')==='cost' ? 'Diferencia anual de costo' : 'ΔVPN' }} USD {{ $money($delta['difference']) }} · Ahorro mensual para igualar USD {{ $money($delta['monthly'] ?? null) }}.</p>@endforeach
@if($data['controls'])
<table><thead><tr><th scope="col">Opción e indicador</th><th class="num" scope="col">Aplicación</th><th class="num" scope="col">Memoria</th><th class="num" scope="col">Diferencia</th><th scope="col">Estado</th></tr></thead><tbody>
@foreach($data['controls'] as $control)<tr><th scope="row">{{ $optionName($control['alternative']) }} · {{ $control['label'] ?? strtoupper($control['indicator']) }}@if(isset($visibleEvidence[$control['annex']]))<br>Anexo {{ $control['annex'] }}@endif</th><td class="num">{{ $control['application'] ?? '—' }}</td><td class="num">{{ $control['manual'] ?? '—' }}</td><td class="num">{{ $control['difference']===null ? 'Indeterminado' : number_format($control['difference'],5) }}</td><td>{{ $control['within'] ? 'Dentro de tolerancia' : 'Revisión pendiente' }}</td></tr>@endforeach
</tbody></table>
@foreach($data['controls'] as $control)
<p><strong>{{ $optionName($control['alternative']) }} · {{ $control['label'] ?? strtoupper($control['indicator']) }}@if(isset($visibleEvidence[$control['annex']])) · Anexo {{ $control['annex'] }}@endif</strong><br>{{ $control['procedure'] }}</p>
@endforeach
@else<p>Memorias independientes pendientes.</p>@endif
@if($data['blockers'])<h3>Condiciones asociadas al expediente</h3><ul>@foreach($data['blockers'] as $item)<li>{{ $item }}</li>@endforeach</ul>@endif
@if($data['replacements'] ?? null)
<h3>Vida económica y reemplazo</h3>
@foreach($data['replacements'] as $analysis)
<p><strong>{{ $analysis['title'] }}</strong> · Edad económica {{ $analysis['results']['best'] }} años
@foreach($analysis['results']['years'] as $age=>$cost) · {{ $age }} años, CAUE USD {{ $money($cost) }} @endforeach
@if(isset($visibleEvidence[$analysis['evidence_id']])) · Anexo {{ $analysis['evidence_id'] }} @endif.</p>
@endforeach
@endif
<h2>5. Manual breve e índice de anexos</h2>
<ol><li>En Contabilidad, abre un mes, adjunta los respaldos, publica asientos y revisa la cuenta T.</li><li>En Costos del periodo, registra consumo, conversión y producción terminada, o ingresa un costo unitario respaldado.</li><li>En Inversiones, registra los costos y el método de ahorro. Guarda el escenario y revisa los flujos y sus fuentes.</li><li>En Informes, adjunta la memoria externa y registra los resultados desde una cuenta revisora.</li></ol>
<table><thead><tr><th scope="col">Anexo</th><th scope="col">Documento</th><th scope="col">Origen y localizador</th></tr></thead><tbody>
@forelse(array_filter($data['annexes'],fn ($file) => isset($visibleEvidence[$file['id']])) as $file)<tr><th scope="row">{{ $file['id'] }}</th><td>{{ $file['title'] }}</td><td>{{ $file['origin'] }} · {{ $file['locator'] }}</td></tr>@empty<tr><td colspan="3">Anexos pendientes.</td></tr>@endforelse
</tbody></table>
<h3>Correspondencia entre cifras y anexos</h3>
<table><thead><tr><th scope="col">Ámbito</th><th scope="col">Anexos</th><th scope="col">Datos respaldados</th></tr></thead><tbody>
@foreach(['Datos generales'=>$source['general'],...array_map(fn($option)=>$option['fields'],$source['alternatives'])] as $code=>$fields)
@php
$groups=collect($fields)->map(function ($input) use ($visibleEvidence) {
    $input['sources'] = array_filter($input['sources'] ?? [], fn ($file) => isset($visibleEvidence[$file['id']]));
    return $input;
})->filter(fn($input)=>!empty($input['sources']))
    ->groupBy(fn($input)=>collect($input['sources'])->pluck('id')->sort()->implode(', '));
@endphp
@foreach($groups as $documentSet=>$records)
<tr><th scope="row">{{ $code }}</th><td>{{ $documentSet }}</td><td>{{ $records->pluck('label')->implode(' · ') }}</td></tr>
@endforeach
@endforeach
</tbody></table>
</body></html>
