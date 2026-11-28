<!doctype html><html lang="es-SV"><head><meta charset="utf-8"><style>
@page{margin:47px}body{font:10.5px DejaVu Sans,sans-serif;color:#183a2c}h1{font:26px DejaVu Serif,serif}h2{font:17px DejaVu Serif,serif}p{line-height:1.55}table{width:100%;border-collapse:collapse}th,td{text-align:left;padding:8px 5px;border-bottom:1px solid #dce4db}thead{background:#e7efe5}.num{text-align:right}.meta{font-size:8px;word-wrap:break-word}.state{background:#edf3e7;padding:12px}
</style></head><body><p>HAPPY DAY · CAFETERÍA</p><h1>Decisión de inversión</h1>
<p>Corrida #{{ $data['run'] }} · Motor {{ $data['engine'] }} · {{ $report->state==='verified' ? 'Verificado' : 'Preliminar' }} · Defensa</p>
<p>{{ $data['years'] }} años · TMAR real {{ number_format(100*$data['rate'],2) }} % · Perspectiva {{ $data['perspective']==='cash' ? 'caja' : 'económica' }}</p>
<p class="state"><strong>{{ $data['state'] }}</strong> @if($data['winner']) · {{ $data['alternatives'][$data['winner']]['name'] }} @endif</p>
@include('informes.summary-table')
<h2>Datos por completar</h2>
@foreach($data['alternatives'] as $code=>$row)@if($row['missing'])<p><strong>{{ $code }}</strong> · {{ implode(' · ',$row['missing']) }}</p>@endif @endforeach
<p class="meta">Huella de la corrida {{ $data['fingerprint'] }}</p></body></html>

