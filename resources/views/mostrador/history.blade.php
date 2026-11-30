@extends('layouts.app')
@section('title','Resúmenes históricos')
@section('content')
<header class="page-head"><div><h1>Resúmenes históricos</h1><p>Registra ventas agregadas respaldadas por cuadernos de días anteriores.</p></div><a class="btn btn-secondary" href="{{ route('pos.overview',$case) }}">Control diario</a></header>
<section class="panel"><h2>Registrar resumen respaldado</h2>
<form method="post" action="{{ route('pos.history.save',$case) }}" class="form-stack" data-busy>@csrf
<input type="hidden" name="key" value="{{ old('key',$key) }}">
<div class="form-row"><label>Desde<input name="start" value="{{ old('start') }}" type="date" required></label>
<label>Hasta<input name="end" value="{{ old('end') }}" type="date" required></label>
<label>Total USD<input name="total" value="{{ old('total') }}" type="number" step=".01" min=".01" required></label>
<label>IVA documentado USD<input name="tax" value="{{ old('tax') }}" type="number" step=".01" min="0" required></label></div>
<div class="form-row"><label>Medio<select name="method"><option value="cash">Efectivo</option><option value="transfer">Transferencia</option></select></label>
<label>Respaldo<select name="evidence" required><option value="">Selecciona un documento</option>@foreach($files as $file)<option value="{{ $file->id }}" @selected(old('evidence')==$file->id)>{{ $file->title }}</option>@endforeach</select></label></div>
<label>Cobertura y granularidad<input name="coverage" maxlength="500" value="{{ old('coverage') }}" placeholder="Ej. Una semana, solo ventas de almuerzo anotadas en el cuaderno" required></label>
<button class="btn btn-primary">Registrar resumen</button>
</form></section>
<section class="panel"><h2>Resúmenes registrados</h2>
<table><thead><tr><th scope="col">Cobertura</th><th scope="col">Importe USD</th><th scope="col">Diario</th></tr></thead><tbody>
@forelse($summaries as $summary)
<tr><td>{{ $summary->starts_on }} a {{ $summary->ends_on }}<br>{{ $summary->coverage }}</td><td>{{ \App\Services\Operacion\Dinero::decimal($summary->total) }}</td>
<td><a href="{{ route('entries.show',[$case,$summary->entry_id]) }}">Ver asiento</a></td></tr>
@empty<tr><td colspan="3">Todavía no hay resúmenes históricos.</td></tr>@endforelse
</tbody></table>@include('layouts.pagination',['items'=>$summaries])</section>
@endsection
