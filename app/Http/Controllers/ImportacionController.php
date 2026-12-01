<?php

namespace App\Http\Controllers;

use App\Models\CaseFile;
use App\Models\Evidence;
use App\Models\ImportBatch;
use App\Services\Contabilidad\ImportarLibro;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class ImportacionController extends Controller
{
    public function index(Request $request, CaseFile $case, int $period)
    {
        Gate::authorize('account', $case);
        $period = $case->periods()->findOrFail($period);
        $files = $case->evidence()->visibleTo(request()->user(), $case)->orderBy('title')->get();
        $imports = ImportBatch::where('case_id', $case->id)->where('period_id', $period->id)->latest('id');
        $recent = (clone $imports)->limit(12)->get();
        $selected = $request->filled('lote') ? $imports->findOrFail($request->integer('lote')) : $recent->first();

        return view('contabilidad.import', compact('case', 'period', 'files', 'recent', 'selected'));
    }

    public function preview(Request $request, CaseFile $case, int $period, ImportarLibro $service)
    {
        Gate::authorize('account', $case);
        $data = $request->validate(['file' => 'required|file|mimes:xlsx,csv,txt|max:5120',
            'sheet' => 'required|in:Movimientos,Diario,Balanza,Evidencias',
            'evidence_id' => ['nullable', 'integer', Evidence::visibleRule($case, request()->user())]]);
        $file = $data['file'];
        $hash = hash_file('sha256', $file->getRealPath());
        $sheets = $service->read($file, $data['sheet']);
        $record = DB::transaction(function () use ($request, $case, $period, $data, $file, $hash, $sheets, $service) {
            CaseFile::query()->lockForUpdate()->findOrFail($case->id);
            $period = $case->periods()->lockForUpdate()->findOrFail($period);
            abort_unless($period->status === 'open', 409, 'El periodo debe estar abierto para importar.');
            $query = ImportBatch::where('case_id', $case->id)->where('period_id', $period->id);
            $existing = (clone $query)->where('sha256', $hash)->first();
            if ($existing?->state === 'confirmed') {
                return $existing;
            }
            $support = isset($data['evidence_id']) ? (int) $data['evidence_id'] : null;
            $preview = $service->inspect($case, $period, $sheets, $support);
            $payload = ['sheets' => $sheets, 'preview' => $preview];
            $record = $query->updateOrCreate(['case_id' => $case->id, 'period_id' => $period->id, 'sha256' => $hash],
                ['user_id' => $request->user()->id, 'name' => mb_substr($file->getClientOriginalName(), 0, 170), 'state' => $preview['errors'] ? 'invalid' : 'preview', 'payload' => $payload]);

            return $record;
        });

        return redirect()->route('imports.index', [$case, $period, 'lote' => $record->id])->with('status', $record->state === 'confirmed' ? 'El archivo ya fue confirmado.' : 'Vista previa de importación creada.');
    }

    public function confirm(Request $request, CaseFile $case, int $period, int $import, ImportarLibro $service)
    {
        Gate::authorize('account', $case);
        $status = DB::transaction(function () use ($request, $case, $period, $import, $service) {
            CaseFile::query()->lockForUpdate()->findOrFail($case->id);
            $period = $case->periods()->lockForUpdate()->findOrFail($period);
            $batch = ImportBatch::where('case_id', $case->id)->where('period_id', $period->id)->lockForUpdate()->findOrFail($import);
            if ($batch->state === 'confirmed') {
                return 'El archivo ya fue confirmado.';
            }
            abort_unless($period->status === 'open', 409, 'El periodo debe estar abierto para confirmar.');
            $payload = $batch->payload;
            $review = $service->inspect($case, $period, $payload['sheets'], $payload['preview']['default_evidence']);
            $service->confirm($case, $period, $batch, $review, $request->user()->id);

            if ($review['entries']) {
                return 'Importación confirmada. Los asientos se guardaron como borradores.';
            }
            if ($review['movements']) {
                return 'Importación confirmada. Se procesaron movimientos para revisión contable.';
            }

            return $review['pending']
                ? 'Importación confirmada. Se registraron datos pendientes de respaldo.'
                : 'Importación confirmada. Las coincidencias ya estaban registradas.';
        }, 3);

        return redirect()->route('imports.index', [$case, $period, 'lote' => $import])->with('status', $status);
    }

    public function attach(Request $request, CaseFile $case, int $movement)
    {
        Gate::authorize('account', $case);
        $data = $request->validate(['evidence_id' => ['required', 'integer', Evidence::visibleRule($case, request()->user())]]);
        DB::transaction(function () use ($request, $case, $movement, $data) {
            CaseFile::query()->lockForUpdate()->findOrFail($case->id);
            $item = $case->movements()->findOrFail($movement);
            $period = $case->periods()->lockForUpdate()->findOrFail($item->period_id);
            abort_unless($period->status === 'open', 409, 'Abre el periodo para vincular otra evidencia.');
            $item = $case->movements()->lockForUpdate()->findOrFail($movement);
            $item->evidences()->syncWithoutDetaching([$data['evidence_id'] => ['case_id' => $case->id]]);
            if (! $item->evidence_id) {
                $item->update(['evidence_id' => $data['evidence_id']]);
            }
            $case->audit($request->user()->id,'movimiento.respaldo_vinculado',$item,['anexo' => $data['evidence_id']]);
        });

        return back()->with('status','Respaldo vinculado al movimiento.');
    }
}
