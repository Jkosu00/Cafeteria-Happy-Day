<?php

namespace App\Http\Controllers;

use App\Models\Batch;
use App\Models\BatchLine;
use App\Models\CaseFile;
use App\Models\Evidence;
use App\Models\Recipe;
use App\Services\Contabilidad\PublicarAsiento;
use App\Services\Costos\CostearLote;
use App\Services\Costos\RegistrarEvento;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class CostoController extends Controller
{
    public function index(CaseFile $case)
    {
        $batches = $case->batches()->with('recipe')->latest('made_on')->limit(100)->get();
        $recipes = Recipe::where('case_id', $case->id)->orderBy('name')->orderByDesc('version')->get();
        $periods = $case->periods()->where('status', 'open')->latest('starts_on')->get();
        $files = $case->evidence()->visibleTo(request()->user(), $case)->orderBy('title')->get();

        return view('costos.index', compact('case', 'batches', 'recipes', 'periods', 'files'));
    }

    public function recipe(Request $request, CaseFile $case)
    {
        Gate::authorize('account', $case);
        $data = $request->validate(['name' => 'required|string|max:150', 'standard_portion' => 'nullable|numeric|min:0|max:1000000', 'instructions' => 'nullable|string|max:2000']);
        DB::transaction(function () use ($case, $request, $data) {
            CaseFile::query()->lockForUpdate()->findOrFail($case->id);
            $version = Recipe::where('case_id', $case->id)->where('name', $data['name'])->max('version') + 1;
            $recipe = Recipe::create($data + ['case_id' => $case->id, 'version' => $version]);
            $case->audit($request->user()->id, 'receta.guardada', $recipe);
        });

        return back()->with('status', 'Versión de receta creada.');
    }

    public function store(Request $request, CaseFile $case)
    {
        Gate::authorize('account', $case);
        $data = $request->validate([
            'code' => 'required|string|max:100', 'recipe_id' => ['required', 'integer', Rule::exists('recipes', 'id')->where('case_id', $case->id)],
            'period_id' => 'required|integer', 'made_on' => 'required|date_format:Y-m-d', 'portions' => 'required|integer|min:1|max:1000000',
            'processed_kg' => 'required|decimal:0,6|gt:0|max:1000000', 'wip_units' => 'nullable|integer|min:0|max:1000000',
            'wip_material' => 'nullable|numeric|min:0|max:100', 'wip_conversion' => 'nullable|numeric|min:0|max:100',
            'planned_controls' => ['nullable', 'array:'.implode(',', array_keys(Batch::stages()))], 'planned_controls.*' => 'nullable|integer|min:0|max:300',
            'note' => 'nullable|string|max:1200', 'evidence_id' => $this->evidenceRule($case),
        ]);
        $batch = DB::transaction(function () use ($case, $request, $data) {
            CaseFile::query()->lockForUpdate()->findOrFail($case->id);
            $period = $case->periods()->lockForUpdate()->findOrFail($data['period_id']);
            PublicarAsiento::assertDate($period, $data['made_on']);
            if ($case->batches()->where('code', $data['code'])->exists()) {
                throw ValidationException::withMessages(['code' => 'Ya existe un lote con ese código.']);
            }
            $data['planned_controls'] = $data['planned_controls'] ?? [];
            $data['wip_units'] = $data['wip_units'] ?? 0;
            if ($data['wip_units'] && (! isset($data['wip_material'],$data['wip_conversion']) || blank($data['note'] ?? null))) {
                throw ValidationException::withMessages(['wip_units' => 'Documenta el avance de materiales y conversión y agrega una observación.']);
            }
            $data['wip_material'] = round(($data['wip_material'] ?? 0) / 100, 6);
            $data['wip_conversion'] = round(($data['wip_conversion'] ?? 0) / 100, 6);
            $batch = $case->batches()->create($data);
            $case->audit($request->user()->id, 'lote.abierto', $batch);

            return $batch;
        });

        return redirect()->route('costs.show', [$case, $batch])->with('status', 'Lote registrado. Puedes agregar consumos y controles.');
    }

    public function show(CaseFile $case, int $batch, CostearLote $service)
    {
        $visible = fn ($query) => $query->visibleTo(request()->user(), $case);
        $batch = $case->batches()->with(['recipe', 'period', 'events.loss', 'losses',
            'evidence' => $visible, 'lines.evidence' => $visible, 'events.evidence' => $visible])->findOrFail($batch);
        $stats = $service->execute($batch);
        $files = $case->evidence()->visibleTo(request()->user(), $case)->orderBy('title')->get();

        return view('costos.show', compact('case', 'batch', 'stats', 'files'));
    }

    public function line(Request $request, CaseFile $case, int $batch)
    {
        Gate::authorize('account', $case);
        $data = $request->validate([
            'category' => ['required', Rule::in(array_keys(BatchLine::categories()))], 'concept' => 'required|string|max:120',
            'quantity' => 'required|decimal:0,6|gt:0|max:1000000', 'unit_cost' => 'required|decimal:0,6|min:0|max:1000000',
            'unit' => 'required|in:kg,g,h,u,l,kWh,usd',
            'standard_quantity' => 'nullable|decimal:0,6|min:0|max:1000000', 'standard_price' => 'nullable|decimal:0,6|min:0|max:1000000',
            'avoidable' => 'nullable|boolean', 'fixed' => 'nullable|boolean', 'evidence_id' => $this->evidenceRule($case),
        ]);
        $allowed = ['mp' => ['kg', 'g', 'u', 'l'], 'mod' => ['h'], 'cif' => ['h', 'usd'], 'cif_real' => ['h', 'usd', 'kWh'], 'package' => ['u'], 'period' => ['usd', 'u', 'h']];
        if (! in_array($data['unit'], $allowed[$data['category']], true)) {
            throw ValidationException::withMessages(['unit' => 'Selecciona una unidad compatible con el rubro.']);
        }
        if ($data['unit'] === 'g') {
            $data['unit'] = 'kg';
            foreach (['quantity', 'standard_quantity'] as $key) {
                if (isset($data[$key])) {
                    $data[$key] = round($data[$key] / 1000, 6);
                }
            }
            foreach (['unit_cost', 'standard_price'] as $key) {
                if (isset($data[$key])) {
                    $data[$key] = round($data[$key] * 1000, 6);
                }
            }
            if ($data['quantity'] <= 0) {
                throw ValidationException::withMessages(['quantity' => 'La cantidad convertida queda por debajo de la precisión del lote.']);
            }
        }
        DB::transaction(function () use ($case, $batch, $request, $data) {
            $batch = $this->lockBatch($case, $batch);
            if ($data['category'] === 'package' && ($data['quantity'] != (int) $data['quantity'] || $batch->lines()->where('category', 'package')->sum('quantity') + $data['quantity'] > $batch->portions)) {
                throw ValidationException::withMessages(['quantity' => 'Ingresa empaques enteros y hasta un empaque por porción buena.']);
            }
            $line = $batch->lines()->create($data + ['case_id' => $case->id]);
            $case->audit($request->user()->id, 'lote.consumo_registrado', $line);
        });

        return back()->with('status', 'Línea de costo agregada.');
    }

    public function event(Request $request, CaseFile $case, int $batch, RegistrarEvento $service)
    {
        Gate::authorize('account', $case);
        $data = $request->validate($this->eventRules($case));
        DB::transaction(function () use ($case, $batch, $request, $service, $data) {
            $batch = $this->lockBatch($case, $batch);
            $this->validateEvent($batch, $data);
            $service->execute($case, $batch, $data, $request->user()->id);
        });

        return back()->with('status', 'Evento registrado en la bitácora.');
    }

    public function importEvents(Request $request, CaseFile $case, int $batch, RegistrarEvento $service)
    {
        Gate::authorize('account', $case);
        $file = $request->validate(['file' => 'required|file|mimes:csv,txt|max:1024'])['file'];
        $handle = fopen($file->getRealPath(), 'rb');
        $header = fgetcsv($handle, 0, ',', '"', '') ?: [];
        if (isset($header[0])) {
            $header[0] = preg_replace('/^\xEF\xBB\xBF/', '', $header[0]);
        }
        $expected = explode(',', 'id_evento,id_lote,fecha,hora_local,etapa,tipo_evento,instrumento,valor,unidad,causa,kg_descartados,costo_evitable_usd_kg,responsable_codigo,id_evidencia,observacion');
        if ($header !== $expected) {
            fclose($handle);
            throw ValidationException::withMessages(['file' => 'Usa los encabezados de medicion-lotes.csv.']);
        }
        $rows = [];
        while (($columns = fgetcsv($handle, 0, ',', '"', '')) !== false) {
            if ($columns === [null]) {
                continue;
            }
            if (count($columns) !== count($expected) || count($rows) >= 500) {
                fclose($handle);
                throw ValidationException::withMessages(['file' => 'Fila incompleta o máximo de 500 eventos superado.']);
            }
            $rows[] = array_map(fn ($v) => trim((string) $v) === '' ? null : trim((string) $v), array_combine($expected, $columns));
        }
        fclose($handle);
        if (! $rows) {
            throw ValidationException::withMessages(['file' => 'El archivo no contiene eventos.']);
        }
        DB::transaction(function () use ($case, $batch, $request, $service, $rows) {
            $batch = $this->lockBatch($case, $batch);
            foreach ($rows as $i => $row) {
                $line = $i + 2;
                $data = ['event_key' => $row['id_evento'], 'observed_at' => $row['fecha'].'T'.$row['hora_local'],
                    'stage' => $row['etapa'], 'kind' => $row['tipo_evento'], 'value' => $row['valor'], 'unit' => $row['unidad'],
                    'instrument' => $row['instrumento'], 'responsible' => $row['responsable_codigo'], 'evidence_id' => $row['id_evidencia'], 'note' => $row['observacion'],
                    'kg' => $row['kg_descartados'], 'avoidable_cost_kg' => $row['costo_evitable_usd_kg'], 'cause' => $row['causa']];
                if ($row['id_lote'] !== $batch->code) {
                    throw ValidationException::withMessages(['file' => "Fila $line, id_lote: indica {$batch->code}."]);
                }
                try {
                    $validated = Validator::make($data, $this->eventRules($case))->validate();
                    $this->validateEvent($batch, $validated);
                    $service->execute($case, $batch, $validated, $request->user()->id);
                } catch (ValidationException $exception) {
                    throw ValidationException::withMessages(['file' => "Fila $line: ".collect($exception->errors())->flatten()->implode(' ')]);
                }
            }
        });

        return back()->with('status', 'Mediciones importadas en una sola transacción.');
    }

    private function lockBatch(CaseFile $case, int $id): Batch
    {
        CaseFile::query()->lockForUpdate()->findOrFail($case->id);
        $batch = $case->batches()->findOrFail($id);
        $period = $case->periods()->lockForUpdate()->findOrFail($batch->period_id);
        abort_unless($period->status === 'open', 409, 'El periodo del lote debe estar abierto para editarlo.');

        return $case->batches()->lockForUpdate()->findOrFail($id);
    }

    private function evidenceRule(CaseFile $case): array
    {
        return ['nullable', 'integer', Evidence::visibleRule($case, request()->user())];
    }

    private function eventRules(CaseFile $case): array
    {
        return [
            'event_key' => 'required|string|max:100', 'kind' => 'required|in:reading,deviation,loss,no_incident',
            'stage' => ['required', Rule::in(array_keys(Batch::stages()))], 'observed_at' => 'required|date_format:Y-m-d\TH:i',
            'responsible' => 'required|string|max:100', 'value' => 'nullable|decimal:0,6|min:-100000|max:100000',
            'unit' => 'nullable|in:C,min,h,kg,u', 'instrument' => 'nullable|string|max:100', 'note' => 'nullable|string|max:1200',
            'kg' => 'nullable|decimal:0,6|min:0|max:1000000', 'avoidable_cost_kg' => 'nullable|decimal:0,6|min:0|max:100000',
            'cause' => 'nullable|string|max:180', 'abnormal' => 'nullable|boolean', 'storage_related' => 'nullable|boolean',
            'correction_of' => 'nullable|integer', 'evidence_id' => $this->evidenceRule($case),
        ];
    }

    private function validateEvent(Batch $batch, array $data): void
    {
        $date = substr($data['observed_at'], 0, 10);
        $period = $batch->period;
        if ($date < $batch->made_on->toDateString() || $date > $period->ends_on->toDateString()) {
            throw ValidationException::withMessages(['observed_at' => 'La lectura debe ocurrir desde la fecha del lote y dentro de su periodo.']);
        }
        if (in_array($data['kind'], ['reading', 'deviation'], true) && (! isset($data['value'],$data['unit']) || blank($data['instrument'] ?? null))) {
            throw ValidationException::withMessages(['value' => 'Indica una lectura, unidad e instrumento de medición.']);
        }
        if ($data['kind'] === 'loss' && (float) ($data['kg'] ?? 0) <= 0) {
            throw ValidationException::withMessages(['kg' => 'Indica un descarte positivo.']);
        }
        if ((float) ($data['kg'] ?? 0) > 0 && (blank($data['cause'] ?? null) || $data['kind'] === 'no_incident')) {
            throw ValidationException::withMessages(['cause' => 'Documenta la causa y registra el evento como descarte o desviación.']);
        }
    }
}
