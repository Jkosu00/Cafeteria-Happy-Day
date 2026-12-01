@php
$recover=(int)old('saving_option')===$alternative->id;
$method=$recover ? old('method','unknown') : ($saving['method'] ?? 'unknown');
$legacy=$inputs->get("alt.{$alternative->code}.benefit");
@endphp
<details @if($recover) open @endif><summary>Costos y ahorro esperado</summary>
@if(!$saving && $legacy?->value!==null)
<p>Supuesto del expediente · USD {{ number_format((float)$legacy->value/12,2) }} al mes.</p>
@elseif($saving)
<p class="meta">{{ match($saving['method']) {'monthly'=>'Importe mensual capturado','quantity'=>'Estimación por cantidades','unknown'=>'Ahorro todavía desconocido'} }}
@if(isset($saving['origin'])) · {{ $saving['origin'] }} @endif</p>
@endif
<form action="{{ route('decisions.savings',[$case,$alternative]) }}" method="post" class="form-stack" data-savings-form data-busy>@csrf @method('PATCH')
<input name="version" type="hidden" value="{{ $alternative->version }}"><input name="saving_option" type="hidden" value="{{ $alternative->id }}">
<fieldset class="form-stack"><legend>Método de ahorro</legend>
@foreach(['monthly'=>'Conozco el ahorro mensual','quantity'=>'Quiero estimarlo','unknown'=>'Todavía no conozco el ahorro'] as $key=>$label)
<label class="hd-choice"><input type="radio" name="method" value="{{ $key }}" @checked($method===$key)> <span>{{ $label }}</span></label>
@endforeach</fieldset>
<div data-method="monthly"><label>Ahorro mensual USD<input type="number" step=".0001" name="monthly" value="{{ $recover ? old('monthly') : ($saving['monthly'] ?? '') }}"></label></div>
<div data-method="quantity" class="form-row"><label>Merma evitada (kg por mes)<input type="number" step=".0001" name="avoided_kg" value="{{ $recover ? old('avoided_kg') : ($saving['avoided_kg'] ?? '') }}"></label>
<label>Costo evitable USD/kg<input type="number" min="0" step=".0001" name="avoidable_price" value="{{ $recover ? old('avoidable_price') : ($saving['avoidable_price'] ?? '') }}"></label></div>
<div data-method="monthly quantity" class="form-stack">
<div class="form-row"><label>Periodo observado<input type="month" name="period" value="{{ $recover ? old('period') : ($saving['period'] ?? '') }}"></label>
<label>Origen<input name="origin" maxlength="180" value="{{ $recover ? old('origin') : ($saving['origin'] ?? '') }}"></label>
<label>Tipo de dato<select name="nature"><option value="estimated">Estimación</option><option value="documented" @selected(($recover ? old('nature') : ($saving['nature'] ?? ''))==='documented')>Medición respaldada</option></select></label></div>
@include('evidence.select',['field'=>'evidence_id','selected'=>$recover ? old('evidence_id') : ($saving['evidence_id'] ?? null)])
@include('evidence.select',['field'=>'corroborating_evidence_id','fieldLabel'=>'Segundo respaldo','selected'=>$recover ? old('corroborating_evidence_id') : ($saving['corroborating_evidence_id'] ?? null)])
<p class="meta">Captura un valor negativo si la intervención aumentó la merma. Usa cero si el resultado observado fue cero.</p>
</div>
<p data-method="unknown" class="meta">Con los costos completos puedes calcular el costo anual y el ahorro mensual mínimo. El VPN y la rentabilidad esperada quedarán pendientes.</p>
<button class="btn btn-secondary">Guardar método de ahorro</button>
</form>
</details>

