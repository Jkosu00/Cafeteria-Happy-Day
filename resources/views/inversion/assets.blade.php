@if(!$alternative->zero_baseline)
<details id="activos-{{ $alternative->code }}" @if((int)old('asset_editing')===$alternative->id) open @endif><summary>Desglosar instrumentos y activos</summary>
<p class="muted">Clasifica cada partida, incluida la dotación disponible. Con un desglose guardado, la proyección toma la depreciación de sus bienes capitalizables. Los USD de inversión inicial y operación se capturan como supuestos del paquete.</p>
<form method="post" action="{{ route('investment.assets',[$case,$alternative]) }}" class="form-stack form-section" data-busy>@csrf @method('PATCH')
<input type="hidden" name="asset_editing" value="{{ $alternative->id }}"><input type="hidden" name="version" value="{{ $alternative->version }}">
@php
$existing=$alternative->assets->values();
$assetCount=max(1,min(30,$existing->count()+2));
@endphp
@for($i=0;$i<$assetCount;$i++)
@php $asset=$existing->get($i); $prefix="assets.$i"; @endphp
<div class="datum">
<div class="form-row">
<label>Partida<input name="assets[{{ $i }}][name]" value="{{ old($prefix.'.name',$asset?->name) }}" maxlength="180"></label>
<label>Clasificación<select name="assets[{{ $i }}][classification]">@foreach(\App\Models\Asset::classifications() as $key=>$label)<option value="{{ $key }}" @selected(old($prefix.'.classification',$asset?->classification ?? 'capital')===$key)>{{ $label }}</option>@endforeach</select></label>
<label>Costo total USD<input name="assets[{{ $i }}][cost]" type="number" min="0" step=".01" value="{{ old($prefix.'.cost',$asset?->cost) }}"></label>
<label>Residual USD<input name="assets[{{ $i }}][residual]" type="number" min="0" step=".01" value="{{ old($prefix.'.residual',$asset?->residual) }}"></label>
</div>
<div class="form-row form-section">
<label>Vida contable (años)<input name="assets[{{ $i }}][life]" type="number" min="1" max="100" value="{{ old($prefix.'.life',$asset?->life) }}"></label>
<label>Vida fiscal (años)<input name="assets[{{ $i }}][fiscal_life]" type="number" min="1" max="100" value="{{ old($prefix.'.fiscal_life',$asset?->fiscal_life) }}"></label>
@include('evidence.select',['field'=>"assets[$i][evidence_id]",'selected'=>old($prefix.'.evidence_id',$asset?->evidence_id)])
@include('evidence.select',['field'=>"assets[$i][corroborating_evidence_id]",'fieldLabel'=>'Segundo respaldo','selected'=>old($prefix.'.corroborating_evidence_id',$asset?->corroborating_evidence_id)])
<label>Política o justificación<input name="assets[{{ $i }}][policy]" value="{{ old($prefix.'.policy',$asset?->policy) }}" maxlength="1000"></label>
</div></div>
@endfor
<p class="meta">Deja el nombre vacío para retirar una línea de la próxima versión.</p><button class="btn btn-secondary">Guardar desglose {{ $alternative->code }}</button>
</form></details>
@endif

