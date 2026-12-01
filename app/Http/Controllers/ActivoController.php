<?php

namespace App\Http\Controllers;

use App\Models\Asset;
use App\Models\CaseFile;
use App\Models\Evidence;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ActivoController extends Controller
{
    public function update(Request $request, CaseFile $case, int $alternative)
    {
        Gate::authorize('evaluate', $case);
        $data = $request->validate([
            'version' => 'required|integer|min:1', 'assets' => 'nullable|array|max:30',
            'assets.*.name' => 'nullable|string|max:180', 'assets.*.classification' => ['required', Rule::in(array_keys(Asset::classifications()))],
            'assets.*.cost' => 'nullable|decimal:0,2|min:0|max:999999999', 'assets.*.residual' => 'nullable|decimal:0,2|min:0|max:999999999',
            'assets.*.life' => 'nullable|integer|min:1|max:100', 'assets.*.fiscal_life' => 'nullable|integer|min:1|max:100',
            'assets.*.policy' => 'nullable|string|max:1000', 'assets.*.evidence_id' => ['nullable', 'integer', Evidence::visibleRule($case, request()->user())],
            'assets.*.corroborating_evidence_id' => ['nullable', 'integer', 'different:assets.*.evidence_id', Evidence::visibleRule($case, request()->user())],
        ]);
        $rows = array_filter($data['assets'] ?? [], fn ($row) => ! blank($row['name'] ?? null));
        foreach ($rows as $i => $row) {
            if (! isset($row['cost']) || blank($row['policy'] ?? null)) {
                throw ValidationException::withMessages(["assets.$i.cost" => 'Indica importe y política para cada partida identificada.']);
            }
            if ($row['classification'] === 'capital' && (! isset($row['life'],$row['residual']) || (float) $row['residual'] > (float) $row['cost'])) {
                throw ValidationException::withMessages(["assets.$i.residual" => 'Completa vida contable y residual entre cero y el costo.']);
            }
        }
        DB::transaction(function () use ($case, $alternative, $rows, $data, $request) {
            CaseFile::query()->lockForUpdate()->findOrFail($case->id);
            $record = $case->alternatives()->where('zero_baseline',false)->whereNull('archived_at')->lockForUpdate()->findOrFail($alternative);
            abort_unless($record->version === (int) $data['version'], 409, 'La alternativa cambió. Recarga antes de guardar.');
            $record->assets()->delete();
            $record->assets()->createMany(array_map(fn ($row) => $row + ['case_id' => $case->id], $rows));
            $record->increment('version');
            $case->audit($request->user()->id, 'activos.versionados', $record, ['version' => $record->version, 'partidas' => count($rows)]);
        });

        return back()->with('status','Desglose guardado para la próxima corrida.');
    }
}
