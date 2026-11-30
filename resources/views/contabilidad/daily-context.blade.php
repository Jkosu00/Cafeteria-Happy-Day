@php
$operation=$entry->movement?->dailyOperation;
$document=$operation?->original ?? $operation;
@endphp
@if($operation)
<section class="panel">
<div class="group-title"><div><h2>{{ \App\Models\DailyOperation::labels()[$operation->kind] }}</h2><p>{{ $operation->party }} · {{ $entry->posted_on->format('d/m/Y') }}</p></div><x-status :value="$entry->status" /></div>
<div class="totals"><span>Importe <strong>USD {{ number_format((float)$operation->amount,2) }}</strong></span>
@if($document->due_on)<span>Vencimiento <strong>{{ $document->due_on->format('d/m/Y') }}</strong></span><span>Saldo del documento <strong>USD {{ number_format((float)$document->balance(),2) }}</strong></span>@endif</div>
<div class="actions">
@if($operation->original)
<a class="btn btn-secondary" href="{{ route('entries.show',[$case,$document->movement->entries->firstWhere('reverses_id',null)]) }}">Ver documento original</a>
@elseif($document->due_on && $document->posted() && (float)$document->balance()>0)
@can('operate',$case)<a class="btn btn-primary" href="{{ route('daily.form',[$case,'tipo'=>$operation->kind==='sale' ? 'collect' : 'pay','documento'=>$document->id]) }}">{{ $operation->kind==='sale' ? 'Registrar cobro' : 'Pagar factura' }}</a>@endcan
@endif
@can('operate',$case)
@if($entry->status==='draft' && $period->status==='open')
<form method="post" action="{{ route('daily.publish',[$case,$entry]) }}" data-busy>@csrf<input name="version" type="hidden" value="{{ $entry->version }}"><button class="btn btn-primary" data-busy-label="Confirmando…">Confirmar registro</button></form>
@endif
@if(!$operation->original_id)<a href="{{ route('daily.form',[$case,'copia'=>$operation->id]) }}" class="btn btn-secondary">Duplicar como borrador</a>@endif
@endcan
@if($entry->status==='published')<a href="{{ route('periods.worksheet',[$case,$period]) }}" class="btn btn-secondary">Ver estados del periodo</a>@endif
</div>
@if(!$operation->original_id && $operation->settlements->isNotEmpty())
<h3 class="form-section">Liquidaciones</h3>
<div class="table-wrap"><table><thead><tr><th scope="col">Fecha y concepto</th><th scope="col">Estado</th><th class="num" scope="col">Importe USD</th></tr></thead><tbody>
@foreach($operation->settlements as $payment)
@php $paymentEntry=$payment->movement->entries->firstWhere('reverses_id',null); @endphp
<tr><th scope="row"><a href="{{ route('entries.show',[$case,$paymentEntry]) }}">{{ $payment->movement->description }}</a><br><small>{{ $payment->movement->occurred_on->format('d/m/Y') }}</small></th>
<td><x-status :value="$paymentEntry->reversal ? 'Revertido' : $paymentEntry->status" /></td><td class="num">{{ number_format((float)$payment->amount,2) }}</td></tr>
@endforeach
</tbody></table></div>
@endif
</section>
@endif

