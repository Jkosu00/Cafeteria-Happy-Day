@if($pendingMovements->isNotEmpty())
<section class="panel"><h2>Movimientos sin asiento</h2>
<div class="table-wrap"><table><thead><tr><th scope="col">Referencia</th><th scope="col">Concepto</th><th class="num" scope="col">Importe USD</th><th scope="col">Respaldo</th><th scope="col">Acción</th></tr></thead><tbody>
@foreach($pendingMovements as $movement)
<tr><th scope="row">{{ $movement->reference }}</th><td>{{ $movement->description }}</td><td class="num">{{ number_format((float)$movement->amount,2) }}</td>
<td>{{ $movement->evidence_id ? 'Anexo '.$movement->evidence_id : 'Pendiente' }}</td>
<td>@can('account',$case)@if($period->status==='open')<a class="btn btn-secondary" href="{{ route('movements.prepare',[$case,$movement]) }}">Preparar asiento</a>@endif
@if(in_array($period->status,['open','review'],true))<details><summary>Excluir con motivo</summary>
<form method="post" action="{{ route('movements.exclude',[$case,$movement]) }}" class="form-stack" data-busy>@csrf
<label>Motivo de exclusión<input name="reason" required minlength="8" maxlength="500"></label><button class="btn btn-secondary">Guardar exclusión</button></form></details>@endif @endcan</td></tr>
@endforeach
</tbody></table></div></section>
@endif

