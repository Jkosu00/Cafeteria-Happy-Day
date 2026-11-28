<?php

namespace App\Services\Contabilidad;

use App\Models\CaseFile;
use App\Models\Entry;
use App\Models\Period;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PublicarAsiento
{
    public function __construct(private Libro $libro,private RegistroDiario $diario,private RevisarArrastres $arrastres) {}

    public function execute(CaseFile $case, int $entryId, int $version, int $actor): Entry
    {
        return DB::transaction(function () use ($case, $entryId, $version, $actor) {
            CaseFile::query()->lockForUpdate()->findOrFail($case->id);
            $entry = $case->entries()->findOrFail($entryId);
            $period = $case->periods()->lockForUpdate()->findOrFail($entry->period_id);
            $entry = $case->entries()->lockForUpdate()->findOrFail($entryId);

            return $this->publishLocked($case, $period, $entry, $version, $actor);
        }, 3);
    }

    public function publishLocked(CaseFile $case, Period $period, Entry $entry, int $version, int $actor): Entry
    {
        if ($entry->status === 'published' && $entry->version === $version + 1) {
            return $entry;
        }
        abort_unless($entry->version === $version && $entry->status === 'draft', 409, 'El asiento cambió. Abre el diario y vuelve a intentarlo.');
        self::assertDate($period, $entry->posted_on->toDateString());
        $operationSource = DB::table('operational_sources')->where('case_id',$case->id)->where('movement_id',$entry->movement_id)->exists();
        if ($case->scope === 'real' && ! $entry->movement?->evidence_id && !$operationSource) {
            throw ValidationException::withMessages(['asiento' => 'Vincula un respaldo empresarial al movimiento antes de publicar.']);
        }
        $lines = $entry->lines()->with('account')->get();
        $totals = $this->libro->totales($lines->toArray());
        if ($lines->count() < 2 || $lines->contains(fn ($line) => ! $line->account->active)) {
            throw ValidationException::withMessages(['asiento' => 'El asiento requiere al menos dos líneas en cuentas activas.']);
        }
        if (bccomp($totals['difference'], '0', 2) !== 0) {
            throw ValidationException::withMessages(['asiento' => 'Asiento descuadrado. Diferencia de USD '.$totals['difference'].'. Corrige el debe y el haber.']);
        }
        if (!$operationSource) {
            $this->diario->assertPosting($entry,$lines);
        }
        $entry->update(['status' => 'published', 'number' => $period->next_number, 'published_at' => now(), 'version' => $entry->version + 1]);
        $period->increment('next_number');
        $case->audit($actor, 'asiento.publicado', $entry, $totals);
        $this->arrastres->afterPosting($case,$period,$entry,$lines,$actor);

        return $entry;
    }

    public function reverse(CaseFile $case, int $entryId, int $actor, string $reason): Entry
    {
        return DB::transaction(function () use ($case, $entryId, $actor, $reason) {
            CaseFile::query()->lockForUpdate()->findOrFail($case->id);
            $original = $case->entries()->findOrFail($entryId);
            $period = $case->periods()->lockForUpdate()->findOrFail($original->period_id);
            $original = $case->entries()->lockForUpdate()->findOrFail($entryId);
            if ($existing = $original->reversal()->first()) {
                return $existing;
            }
            abort_unless($original->status === 'published' && $original->kind !== 'reversal', 409, 'Selecciona un asiento publicado original.');
            if (DB::table('operational_sources')->where('case_id',$case->id)->where('movement_id',$original->movement_id)->exists()) {
                throw ValidationException::withMessages(['asiento'=>'Corrige esta operación desde el documento que le dio origen.']);
            }
            $this->diario->assertReversal($original);
            $reverse = $case->entries()->create(['period_id' => $period->id, 'user_id' => $actor, 'kind' => 'reversal','status'=>'draft',
                'posted_on' => $original->posted_on, 'description' => $reason, 'reverses_id' => $original->id, 'movement_id' => $original->movement_id, 'version' => 1]);
            $reverse->lines()->createMany($original->lines->map(fn ($line) => ['case_id' => $case->id, 'account_id' => $line->account_id, 'debit' => $line->credit, 'credit' => $line->debit])->all());
            $case->audit($actor, 'asiento.revertido', $original, ['motivo' => $reason, 'reversion' => $reverse->id]);

            return $this->publishLocked($case, $period, $reverse, 1, $actor);
        }, 3);
    }

    public static function assertDate(Period $period, string $date): void
    {
        abort_if($period->status !== 'open', 409, 'El periodo debe estar abierto.');
        if ($date < $period->starts_on->toDateString() || $date > $period->ends_on->toDateString()) {
            throw ValidationException::withMessages(['posted_on' => 'La fecha debe estar dentro del periodo.']);
        }
    }
}
