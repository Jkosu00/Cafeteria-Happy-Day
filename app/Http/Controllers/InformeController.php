<?php

namespace App\Http\Controllers;

use App\Models\CaseFile;
use App\Models\Evidence;
use App\Services\Informes\ReportService;
use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class InformeController extends Controller
{
    public function index(Request $request, CaseFile $case, ReportService $service)
    {
        if (! \App\Support\BusinessWorkspace::technical() && $request->user()->can('posManage',$case)
            && !$request->user()->can('account',$case) && !$request->user()->can('evaluate',$case) && !$request->user()->can('review',$case)) {
            return redirect()->route('investment.compare',$case);
        }
        $runs = $case->runs()->with('scenarioVersion')->latest('id')->limit(40)->get();
        $run = $request->filled('run') ? $case->runs()->findOrFail($request->integer('run')) : $runs->first();
        $files = $case->evidence()->visibleTo(request()->user(), $case)->where('kind', 'manual')->orderBy('title')->get();
        $visibleEvidence = array_fill_keys($case->evidence()->visibleTo($request->user(), $case)->pluck('id')->all(), true);
        $reports = $case->reports()->with('run.scenarioVersion.period')->when(! $request->user()->can('privateEvidence', $case), fn ($q) => $q->where('audience', 'defense'))->latest('id')->limit(30)->get();
        $controls = $run ? $service->controls($run)->keyBy(fn ($item) => $item->alternative.'.'.$item->indicator) : collect();
        $blockers = $run ? $service->blockers($case, $run) : [];
        $scores = $run ? $run->indicators()->get()->keyBy('alternative') : collect();

        $options=$run ? $service->options($run) : [];
        $currentScores=$scores->map(fn($score,$code)=>$service->metricsFor($run,$score->data,$code));
        $superseded=[];
        foreach ($reports as $report) {
            $scenario=$report->run->scenarioVersion;
            if (!$scenario->period_id) continue;
            $later=$reports->first(fn($item)=>$item->id>$report->id && $item->audience===$report->audience
                && $item->run->scenarioVersion->period_id===$scenario->period_id
                && $item->run->scenarioVersion->decision_id===$scenario->decision_id
                && $item->run->scenarioVersion->period_revision>$scenario->period_revision);
            $superseded[$report->id]=['later'=>$later,'stale'=>$scenario->period?->review_required || $scenario->period?->status!=='closed' || $scenario->period?->revision!==$scenario->period_revision];
        }
        return view('informes.index',compact('case','runs','run','files','visibleEvidence','reports','controls','blockers','scores','options','currentScores','superseded'));
    }

    public function control(Request $request, CaseFile $case, int $run,ReportService $service)
    {
        Gate::authorize('review', $case);
        $data = $request->validate([
            'alternative' => 'required|string|max:12', 'indicator' => ['required', 'string', 'max:64'],
            'indeterminate' => 'sometimes|boolean', 'manual' => 'nullable|decimal:0,10|between:-99999999999,99999999999', 'procedure' => 'required|string|min:12|max:4000',
            'explanation' => 'nullable|string|min:12|max:1500',
            'evidence_id' => ['required', 'integer', Evidence::visibleRule($case, request()->user())->where('kind', 'manual')],
        ]);
        DB::transaction(function () use ($request, $case, $run, $data, $service) {
            CaseFile::query()->lockForUpdate()->findOrFail($case->id);
            $record = $case->runs()->findOrFail($run);
            abort_if($record->user_id === $request->user()->id, 403, 'El control requiere una persona distinta de quien calculó la corrida.');
            $indicator=$record->indicators()->where('alternative',$data['alternative'])->firstOrFail()->data;
            $metric=$service->metricsFor($record,$indicator,$data['alternative'])[$data['indicator']] ?? null;
            $indeterminate=(bool)($data['indeterminate'] ?? false);
            if (!$metric || $metric['status']==='missing' || $indeterminate!==($metric['status']==='indeterminate')
                || $indeterminate===isset($data['manual'])) {
                throw ValidationException::withMessages(['manual'=>'Ingresa un resultado para un indicador calculado o justifica la indeterminación sin valor numérico.']);
            }
            $difference=$indeterminate ? null : $metric['value']-(float)$data['manual'];
            $tolerance=$metric['tolerance'];
            $within=$indeterminate || abs($difference)<=$tolerance+1e-10;
            if (!$within && blank($data['explanation'] ?? null)) {
                throw ValidationException::withMessages(['explanation'=>'Explica la diferencia fuera de tolerancia.']);
            }
            $procedure=$data['procedure'];
            if (isset($data['explanation'])) $procedure.="\nExplicación: ".$data['explanation'];
            $control=$record->controls()->create([
                'case_id'=>$case->id,'user_id'=>$request->user()->id,'alternative'=>$data['alternative'],
                'indicator'=>$data['indicator'],'evidence_id'=>$data['evidence_id'],'manual'=>$data['manual'] ?? null,
                'difference'=>$difference,'procedure'=>$procedure,'within_tolerance'=>$within,'indeterminate'=>$indeterminate,
            ]);
            $case->audit($request->user()->id, 'control.registrado', $control, ['diferencia' => $difference, 'tolerancia' => $tolerance]);
        });

        return back()->with('status', 'Memoria independiente registrada. Revisa la diferencia calculada.');
    }

    public function store(Request $request, CaseFile $case, int $run, ReportService $service)
    {
        Gate::authorize('evaluate', $case);
        $data = $request->validate(['state' => 'required|in:preliminary,verified', 'audience' => 'required|in:internal,defense']);
        $record = $service->issue($case, $case->runs()->findOrFail($run), $data['state'], $data['audience'], $request->user()->id);

        return redirect()->route('reports.index', [$case, 'run' => $run])->with('status', 'Informe #'.$record->id.' guardado con su instantánea.');
    }

    public function pdf(CaseFile $case, int $report)
    {
        $report = $case->reports()->findOrFail($report);
        if ($report->audience === 'internal' && !(request()->user()->can('evaluate',$case) && $report->user_id===request()->user()->id)) {
            Gate::authorize('privateEvidence', $case);
        }
        $options = new Options;
        $options->setIsRemoteEnabled(false)->setIsPhpEnabled(false)->setDefaultFont('DejaVu Sans');
        $renderer = new Dompdf($options);
        $renderer->setPaper('letter', 'portrait');
        $visibleEvidence = $report->audience === 'internal'
            ? array_fill_keys($case->evidence()->visibleTo(request()->user(), $case)->pluck('id')->all(), true) : [];
        $renderer->loadHtml(view($report->audience === 'internal' ? 'informes.pdf' : 'informes.defense-pdf', [
            'case' => $case, 'report' => $report, 'data' => $report->snapshot, 'visibleEvidence' => $visibleEvidence,
        ])->render(), 'UTF-8');
        $renderer->render();
        $canvas = $renderer->getCanvas();
        $font = $renderer->getFontMetrics()->getFont('DejaVu Sans', 'normal');
        $canvas->page_text(48, $canvas->get_height() - 27, "Happy Day · Informe #{$report->id} · {PAGE_NUM}/{PAGE_COUNT}", $font, 8, [.29, .38, .33]);

        return response($renderer->output(), 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'attachment; filename="happy-day-informe-'.$report->id.'.pdf"', 'Cache-Control' => 'private, no-store']);
    }

    public function defense(CaseFile $case, int $run, ReportService $service)
    {
        $query = $case->runs();
        if (! \App\Support\BusinessWorkspace::technical() && request()->user()->can('posManage',$case) && !request()->user()->can('evaluate',$case) && !request()->user()->can('review',$case)) {
            $query->whereIn('id',$case->reports()->where('audience','defense')->select('run_id'));
        }
        $run = $query->findOrFail($run);

        return response()->view('informes.defense', ['data' => $service->defense($run)])->header('Cache-Control', 'private, no-store');
    }

    public function csv(CaseFile $case, int $run)
    {
        $user = request()->user();
        abort_unless(\App\Support\BusinessWorkspace::technical() || $user->can('account',$case) || $user->can('evaluate',$case) || $user->can('review',$case),403);
        $run = $case->runs()->findOrFail($run);
        $rows = $run->annualRows()->orderBy('alternative')->get();

        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'wb');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['Alternativa', 'Año', 'Beneficios USD', 'Costos USD', 'Flujo neto USD', 'P/F', 'VP USD', 'Impuesto USD', 'Flujo después USD'], ',', '"', '');
            foreach ($rows as $row) {
                $v = $row->data;
                $code = preg_match('/^[A-Z0-9]+$/D', $row->alternative) ? $row->alternative : "'".$row->alternative;
                fputcsv($out, [$code, $v['year'], $v['benefits'], $v['cost'], $v['net'], $v['factor'], $v['present'], $v['tax'], $v['after_net']], ',', '"', '');
            }
            fclose($out);
        }, 'happy-day-flujos-'.$run->id.'.csv', ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'private, no-store']);
    }
}
