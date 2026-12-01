<?php

namespace App\Http\Controllers;

use App\Http\Requests\GuardarOperacionRequest;
use App\Models\CaseFile;
use App\Models\Evidence;
use App\Services\Contabilidad\Libro;
use App\Services\Contabilidad\PublicarAsiento;
use App\Services\GuardarEvidencia;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class AsientoController extends Controller
{
    public function create(Request $request, CaseFile $case, int $period)
    {
        Gate::authorize('account', $case);
        $period = $case->periods()->findOrFail($period);
        abort_unless($period->status === 'open', 409, 'El periodo debe estar abierto.');

        $copyId = $request->validate(['copia' => 'nullable|integer|min:1'])['copia'] ?? null;
        $copy = $copyId ? $case->entries()->with('movement', 'lines')->findOrFail($copyId) : null;
        abort_if($copy?->kind === 'reversal', 409, 'Selecciona el asiento original para duplicar sus datos.');

        return view('contabilidad.operation', ['case' => $case, 'period' => $period, 'entry' => null, 'copy' => $copy,
            'accounts' => $case->accounts()->where('active', true)->orderBy('code')->get(), 'evidence' => $case->evidence()->visibleTo(request()->user(), $case)->orderBy('title')->get()]);
    }

    public function prepare(CaseFile $case, int $movement)
    {
        Gate::authorize('account', $case);
        $imported = $case->movements()->findOrFail($movement);
        $period = $case->periods()->findOrFail($imported->period_id);
        abort_unless($period->status==='open' && !$imported->excluded_at && !$imported->entries()->whereIn('status',['draft','published'])->exists(), 409, 'El movimiento ya tiene asiento o su periodo está cerrado.');

        return view('contabilidad.operation', compact('case', 'period', 'imported') + ['entry' => null,
            'accounts' => $case->accounts()->where('active', true)->orderBy('code')->get(), 'evidence' => $case->evidence()->visibleTo(request()->user(), $case)->orderBy('title')->get()]);
    }

    public function store(GuardarOperacionRequest $request, CaseFile $case, int $period, Libro $libro, GuardarEvidencia $support)
    {
        $data = $request->validated();
        $actor = $request->user()->id;
        $persist = function (Evidence $evidence) use ($case, $period, $data, $actor, $libro) {
            $month = $case->periods()->lockForUpdate()->findOrFail($period);
            PublicarAsiento::assertDate($month, $data['posted_on']);
            $totals = $libro->totales($data['lines']);
            $existing = isset($data['imported_movement']) ? $case->movements()->where('period_id', $period)->lockForUpdate()->findOrFail($data['imported_movement']) : null;
            if ($existing) {
                abort_if($existing->excluded_at || $existing->entries()->whereIn('status',['draft','published'])->exists() || $existing->reference !== $data['reference'], 409, 'El movimiento importado cambió o ya tiene asiento.');
                if (bccomp($totals['debit'], $existing->amount, 2) !== 0) {
                    throw ValidationException::withMessages(['lines' => 'El total del debe debe corresponder al importe registrado del movimiento.']);
                }
                if (! $existing->evidence_id) {
                    $existing->update(['evidence_id' => $evidence->id]);
                }
                $existing->evidences()->syncWithoutDetaching([$evidence->id => ['case_id' => $case->id]]);
                $movement = $existing;
            } else {
                if ($case->movements()->where('reference', $data['reference'])->exists()) {
                    throw ValidationException::withMessages(['reference' => 'Esa referencia ya existe en este expediente. Abre el asiento desde el diario.']);
                }
                $movement = $case->movements()->create([
                    'period_id' => $period, 'evidence_id' => $evidence->id, 'reference' => $data['reference'], 'description' => $data['description'],
                    'type' => $data['type'], 'occurred_on' => $data['posted_on'], 'accrued_on' => $data['accrued_on'] ?? null, 'paid_on' => $data['paid_on'] ?? null,
                    'amount' => $totals['debit'],
                ]);
            }
            $entry = $case->entries()->create(['period_id' => $period, 'movement_id' => $movement->id, 'user_id' => $actor,
                'kind' => $data['kind'], 'posted_on' => $data['posted_on'], 'description' => $data['description']]);
            $this->storeLines($case, $entry, $data['lines']);
            $case->audit($actor, 'asiento.borrador', $entry, ['referencia' => $movement->reference]);

            return $entry;
        };
        $entry = filled($data['evidence_id'] ?? null)
            ? DB::transaction(function () use ($case, $data, $persist) {
                CaseFile::query()->lockForUpdate()->findOrFail($case->id);

                return $persist($case->evidence()->findOrFail($data['evidence_id']));
            })
            : $support->execute($case, $data['file'], [
                'title' => $data['description'], 'kind' => match ($data['type']) {
                    'sale' => 'sale','purchase' => 'invoice', default => 'book'
                },
                'origin' => $data['reference'], 'locator' => 'Documento completo', 'document_date' => $data['posted_on'], 'restricted' => true,
            ], $actor, $persist);

        return redirect()->route('entries.show', [$case, $entry])->with('status', 'Operación guardada. Revisa y publica el asiento.');
    }

    public function show(CaseFile $case, int $entry, Libro $libro)
    {
        $entry = $case->entries()->with('lines.account','movement.evidence','reversal','movement.dailyOperation.original.movement.entries.reversal','movement.dailyOperation.original.settlements.movement.entries.reversal','movement.dailyOperation.settlements.movement.entries.reversal','movement.entries.reversal')->findOrFail($entry);
        $period = $case->periods()->findOrFail($entry->period_id);

        abort_unless(request()->user()->can('bookRead',$case) || \App\Support\BusinessWorkspace::technical(),403);
        if (!request()->user()->can('bookRead',$case)) {
            abort_unless($entry->user_id===request()->user()->id && $entry->movement?->dailyOperation,404);
        }
        $copyPeriod = $period->status === 'open' ? $period : $case->periods()->where('status','open')->latest('starts_on')->first();

        $origin=null;
        if (request()->user()->can('posInspect',$case)) {
            $sale=DB::table('pos_sales')->where('case_id',$case->id)->where('entry_id',$entry->id)->value('id');
            if($sale) $origin=['route'=>'pos.ticket','id'=>$sale,'label'=>'Ver venta de mostrador'];
        }
        if (request()->user()->can('stockRead',$case) && !$origin) {
            $order=DB::table('stock_receipts')->where('case_id',$case->id)->where('entry_id',$entry->id)->value('order_id');
            if(!$order) {
                $order=DB::table('stock_invoices as i')->join('stock_receipts as r','r.id','=','i.receipt_id')
                    ->where('i.case_id',$case->id)->where('i.entry_id',$entry->id)->value('r.order_id');
            }
            if($order) $origin=['route'=>'stock.order','id'=>$order,'label'=>'Ver pedido y recepción'];
        }

        return view('contabilidad.entry', compact('case', 'period', 'entry', 'copyPeriod', 'origin') + ['files' => $case->evidence()->visibleTo(request()->user(), $case)->orderBy('title')->get(), 'totals' => $libro->totales($entry->lines->toArray())]);
    }

    public function edit(CaseFile $case, int $entry)
    {
        Gate::authorize('account', $case);
        $entry = $case->entries()->with('movement', 'lines')->findOrFail($entry);
        $period = $case->periods()->findOrFail($entry->period_id);
        abort_unless($entry->status === 'draft' && $period->status === 'open', 409);

        return view('contabilidad.operation', compact('case', 'period', 'entry') +
            ['accounts' => $case->accounts()->where('active', true)->orderBy('code')->get(), 'evidence' => collect()]);
    }

    public function update(GuardarOperacionRequest $request, CaseFile $case, int $entry, Libro $libro)
    {
        $data = $request->validated();
        $version = (int) $request->validate(['version' => 'required|integer|min:1'])['version'];
        DB::transaction(function () use ($case, $entry, $data, $libro, $version, $request) {
            CaseFile::query()->lockForUpdate()->findOrFail($case->id);
            $record = $case->entries()->findOrFail($entry);
            $period = $case->periods()->lockForUpdate()->findOrFail($record->period_id);
            $record = $case->entries()->lockForUpdate()->findOrFail($entry);
            PublicarAsiento::assertDate($period, $data['posted_on']);
            abort_unless($record->status === 'draft' && $record->version === $version, 409, 'El borrador cambió. Recarga la página.');
            if ($case->movements()->where('reference', $data['reference'])->whereKeyNot($record->movement_id)->exists()) {
                throw ValidationException::withMessages(['reference' => 'Esa referencia ya existe.']);
            }
            if ($record->movement?->dailyOperation && ($data['posted_on']!==$record->movement->occurred_on->toDateString() || $data['reference']!==$record->movement->reference || $data['type']!==$record->movement->type || $data['kind']!=='regular')) {
                throw ValidationException::withMessages(['reference'=>'Conserva la referencia, la fecha y el tipo del registro de caja al editar sus cuentas.']);
            }
            $record->update(['description' => $data['description'], 'posted_on' => $data['posted_on'], 'kind' => $data['kind'], 'version' => $version + 1]);
            $record->movement()->update(['description' => $data['description'], 'reference' => $data['reference'], 'type' => $data['type'],
                'occurred_on' => $data['posted_on'], 'accrued_on' => $data['accrued_on'] ?? null, 'paid_on' => $data['paid_on'] ?? null, 'amount' => $libro->totales($data['lines'])['debit']]);
            $record->lines()->delete();
            $this->storeLines($case, $record, $data['lines']);
            $case->audit($request->user()->id, 'asiento.editado', $record, ['version' => $version + 1]);
        });

        return redirect()->route('entries.show', [$case, $entry])->with('status', 'Borrador actualizado.');
    }

    public function publish(Request $request, CaseFile $case, int $entry, PublicarAsiento $service)
    {
        Gate::authorize('account', $case);
        $version = $request->validate(['version' => 'required|integer|min:1'])['version'];
        $service->execute($case, $entry, $version, $request->user()->id);

        return redirect()->route('entries.show', [$case, $entry])->with('status', 'Asiento publicado. Su efecto ya está en la cuenta T.');
    }

    public function reverse(Request $request, CaseFile $case, int $entry, PublicarAsiento $service)
    {
        Gate::authorize('account', $case);
        $reason = $request->validate(['reason' => 'required|string|min:5|max:500'])['reason'];
        $reversal = $service->reverse($case, $entry, $request->user()->id, $reason);

        return redirect()->route('entries.show', [$case, $reversal])->with('status', 'Reversión publicada.');
    }

    public function discard(Request $request, CaseFile $case, int $entry)
    {
        Gate::authorize('account', $case);
        $periodId = DB::transaction(function () use ($case, $entry, $request) {
            CaseFile::query()->lockForUpdate()->findOrFail($case->id);
            $record = $case->entries()->findOrFail($entry);
            $period = $case->periods()->lockForUpdate()->findOrFail($record->period_id);
            $record = $case->entries()->lockForUpdate()->findOrFail($entry);
            abort_unless(in_array($period->status, ['open', 'review'], true) && $record->status === 'draft', 409);
            $case->audit($request->user()->id, 'asiento.descartado', $record, ['referencia' => $record->movement?->reference]);
            $record->update(['status' => 'discarded', 'version' => $record->version + 1]);

            return $period->id;
        });

        return redirect()->route('periods.show', [$case, $periodId])->with('status', 'Borrador descartado.');
    }

    private function storeLines(CaseFile $case, $entry, array $lines): void
    {
        $entry->lines()->createMany(array_map(fn ($line) => [
            'case_id' => $case->id, 'account_id' => $line['account_id'], 'debit' => $line['debit'] ?? '0.00', 'credit' => $line['credit'] ?? '0.00',
        ],$lines));
    }
}
