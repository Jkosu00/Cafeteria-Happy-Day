<?php

namespace App\Services\Contabilidad;

use App\Models\CaseFile;
use App\Models\Period;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CerrarPeriodo
{
    public function __construct(private Libro $libro) {}

    public function execute(CaseFile $case, int $id, string $action, int $actor, int $revision, ?string $reason): Period
    {
        return DB::transaction(function () use ($case, $id, $action, $actor, $revision, $reason) {
            CaseFile::query()->lockForUpdate()->findOrFail($case->id);
            $period = $case->periods()->lockForUpdate()->findOrFail($id);
            abort_unless($period->revision === $revision, 409, 'El periodo cambió. Recarga la página.');
            $expected = ['review' => 'open', 'return' => 'review', 'close' => 'review', 'reopen' => 'closed'];
            abort_unless($expected[$action] === $period->status, 409, 'La transición no está disponible.');
            if ($action === 'close') {
                $this->validateClose($case, $period);
                $period->review_required=false;
                $period->impacts()->whereNull('resolved_at')->update(['resolved_at'=>now()]);
            }
            $period->status = ['review' => 'review', 'return' => 'open', 'close' => 'closed', 'reopen' => 'open'][$action];
            if ($action === 'reopen') {
                $period->revision++;
            }
            $period->save();
            $case->audit($actor, 'periodo.'.$action, $period, ['revision' => $period->revision, 'motivo' => $reason]);

            return $period;
        }, 3);
    }

    private function validateClose(CaseFile $case, Period $period): void
    {
        $errors = [];
        if (! $period->entries()->where('status', 'published')->exists()) {
            $errors[] = 'Todavía no hay asientos publicados.';
        }
        if ($period->entries()->where('status', 'draft')->exists()) {
            $errors[] = 'Publica o elimina los borradores.';
        }
        if ($case->movements()->where('period_id', $period->id)->unresolved()->exists()) {
            $errors[] = 'Resuelve los movimientos sin asiento o documenta su exclusión antes de cerrar.';
        }
        $worksheet = $this->libro->worksheet($case, $period);
        if (bccomp($worksheet['difference'], '0', 2) !== 0) {
            $errors[] = 'La situación financiera está descuadrada.';
        }
        $accounts = $case->accounts()->whereIn('code', ['1101', '1102', '1104'])->get();
        $observed = $period->reconciliations()->get()->keyBy('account_id');
        foreach ($accounts as $account) {
            $ledger = $this->libro->mayor($case, $period, $account->id);
            if ($account->code !== '1101' && ! $ledger['rows']->count() && bccomp($ledger['opening'], '0', 2) === 0) {
                continue;
            }
            $record = $observed->get($account->id);
            if (! $record || ($case->scope === 'real' && ! $record->evidence_id) || bccomp((string) $record->observed, $ledger['balance'], 2) !== 0) {
                $errors[] = 'Completa la conciliación de '.$account->name.' con saldo de libro USD '.$ledger['balance'].'.';
            }
        }
        if ($case->scope === 'real') {
            $firstPeriod = ! $case->periods()->whereDate('starts_on', '<', $period->starts_on)->where('status', 'closed')->exists();
            if ($firstPeriod && ! $period->entries()->where('kind', 'opening')->where('status', 'published')->exists()) {
                $errors[] = 'Publica los saldos iniciales documentados.';
            }
        }
        if ($errors) {
            throw ValidationException::withMessages(['periodo' => $errors]);
        }
    }
}
