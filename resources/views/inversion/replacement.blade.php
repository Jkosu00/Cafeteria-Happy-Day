<section class="panel"><h2>Vida económica, retiro y reemplazo</h2>
@foreach($replacements as $record)
<details><summary>{{ $record->title }} · {{ $record->created_at->format('d/m/Y') }}</summary>
<div class="totals"><strong>Vida económica · {{ $record->results['best'] }} {{ $record->results['best']===1 ? 'año' : 'años' }}</strong>
@foreach($record->results['years'] as $year=>$value)<span>CAUE a {{ $year }} {{ $year===1 ? 'año' : 'años' }} <strong>{{ $currency($value) }}</strong></span>@endforeach
@if(isset($record->results['keep']))<span>Conservar un año <strong>{{ $currency($record->results['keep']) }}</strong></span>@endif
</div>
@if($record->evidence)<a href="{{ route('evidence.download',[$case,$record->evidence]) }}">Ver respaldo</a>@endif
</details>
@endforeach
@can('evaluate',$case)
<details @if($errors->has('rows')) open @endif><summary>Calcular y guardar un análisis</summary>
<p class="muted">Usa años consecutivos con el mismo servicio. Para evaluar conservar el equipo un año más, registra el valor actual, el valor en un año y los costos del próximo año.</p>
<form method="post" action="{{ route('investment.replacement',[$case,$selected]) }}" class="form-stack form-section" data-busy>@csrf
<label>Nombre del análisis<input name="title" value="{{ old('title','Vida económica') }}" maxlength="150"></label>
<div class="form-row">@foreach(['investment'=>'Inversión del reemplazo USD','current_value'=>'Valor de mercado hoy USD','next_value'=>'Valor de mercado en un año USD','next_cost'=>'Operación y fallas del próximo año USD'] as $key=>$label)
<label>{{ $label }}<input name="{{ $key }}" type="number" min="0" step=".01" value="{{ old($key) }}" @required($key==='investment')></label>@endforeach</div>
<div class="table-wrap"><table><thead><tr><th scope="col">Edad</th><th scope="col">Operación y paradas USD</th><th scope="col">Rescate neto USD</th></tr></thead><tbody>
@for($i=0;$i<min(15,$scenario->years);$i++)
<tr><th scope="row">{{ $i+1 }} {{ $i===0 ? 'año' : 'años' }}</th><td><input aria-label="Costo a {{ $i+1 }} años" name="rows[{{ $i }}][cost]" type="number" min="0" step=".01" value="{{ old("rows.$i.cost") }}"></td>
<td><input aria-label="Rescate a {{ $i+1 }} años" name="rows[{{ $i }}][resale]" type="number" min="0" step=".01" value="{{ old("rows.$i.resale") }}"></td></tr>
@endfor
</tbody></table></div>
@include('evidence.select',['field'=>'evidence_id','selected'=>old('evidence_id')])
<button class="btn btn-primary">Guardar análisis</button>
</form></details>
@endcan
</section>

