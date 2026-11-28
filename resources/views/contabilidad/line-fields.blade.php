<div class="entry-grid" data-row>
<label>Cuenta<select name="lines[{{ $index }}][account_id]" required><option value="">Selecciona cuenta</option>@foreach($accounts as $account)<option value="{{ $account->id }}" @selected(($line['account_id'] ?? null)==$account->id)>{{ $account->label() }}</option>@endforeach</select></label>
<label>Debe USD<input name="lines[{{ $index }}][debit]" value="{{ $line['debit'] ?? '' }}" type="number" min="0" step=".01" placeholder="0.00" data-debit></label>
<label>Haber USD<input name="lines[{{ $index }}][credit]" value="{{ $line['credit'] ?? '' }}" type="number" min="0" step=".01" placeholder="0.00" data-credit></label>
<button class="icon-button" type="button" aria-label="Quitar línea" data-remove><x-icon name="minus" /></button>
</div>

