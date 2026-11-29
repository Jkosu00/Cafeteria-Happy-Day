<?php

namespace App\Http\Controllers;

use App\Models\Alternative;
use App\Models\CaseFile;
use App\Models\Evidence;
use App\Services\Inversion\CompararAlternativas;
use App\Services\Inversion\GuardarCorrida;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class EvaluacionController extends Controller
{
    public function index(Request $request, CaseFile $case)
    {
        $decisions=$case->decisions()->orderBy('id')->get();
        $decision=$request->filled('decision') ? $case->decisions()->findOrFail($request->integer('decision')) : $decisions->first();
        $alternatives=$decision ? $decision->alternatives()->with('checks.evidence','batch','assets')->orderBy('id')->get() : collect();
        $inputs = $case->inputs()->with('evidence')->orderBy('id')->get()->keyBy('key');
        $files = $case->evidence()->visibleTo(request()->user(), $case)->orderBy('title')->get();
        $periods=$case->periods()->where('status','closed')->where('review_required',false)->latest('starts_on')->get();
        $recent=$case->runs()->when($decision,fn($q)=>$q->whereHas('scenarioVersion',fn($s)=>$s->where('decision_id',$decision->id)))->latest('id')->first();

        $preparations = DB::table('stock_preparations')->where('case_id',$case->id)->whereIn('status',['ready','closed'])
            ->latest('id')->limit(6)->get(['id','label','portions','material_cost','conversion_cost']);
        $storageLosses = DB::table('stock_moves as m')->join('stock_items as i','i.id','=','m.item_id')
            ->where('m.case_id',$case->id)->where('m.kind','waste')->where('m.occurred_on','>=',today()->subDays(30)->toDateString())
            ->selectRaw("COALESCE(m.loss_stage,'pending') AS stage,i.unit,-SUM(m.quantity) AS quantity,-SUM(m.value) AS cost")
            ->groupByRaw("COALESCE(m.loss_stage,'pending'),i.unit")->get();

        $costAccounts = $case->accounts()->where('group','expense')->where('active',true)->orderBy('code')->get();
        return view('inversion.index', compact('costAccounts','case','alternatives','inputs','files','periods','recent','decision','decisions','preparations','storageLosses'));
    }

    public function update(Request $request, CaseFile $case, int $alternative)
    {
        Gate::authorize('evaluate', $case);
        $evidence = Evidence::visibleRule($case, request()->user());
        $data = $request->validate([
            'version' => 'required|integer|min:1', 'name' => 'required|string|max:120', 'package' => 'required|string|max:2000',
            'zero_baseline'=>'nullable|boolean',
            'fields' => ['nullable', 'array:'.implode(',', array_keys(Alternative::fields()))],
            'fields.*.ledger_account' => 'nullable|integer|min:1',
            'fields.*.ledger_factor' => 'nullable|decimal:0,6|gt:0|max:366',
            'fields.*.value' => 'nullable|decimal:0,10|min:0|max:9999999999',
            'fields.*.nature' => 'nullable|in:pending,estimated,documented', 'fields.*.date' => 'nullable|date_format:Y-m-d',
            'fields.*.note' => 'nullable|string|max:1000', 'fields.*.sources' => 'nullable|array|max:20', 'fields.*.sources.*' => ['integer', $evidence],
            'checks' => ['nullable', 'array:'.implode(',', array_keys(Alternative::criteria()))],
            'checks.*.state' => 'required|in:pending,pass,fail', 'checks.*.date' => 'nullable|date_format:Y-m-d',
            'checks.*.note' => 'nullable|string|max:1000', 'checks.*.evidence_id' => ['nullable', 'integer', $evidence],
        ]);
        DB::transaction(function () use ($case, $request, $alternative, $data) {
            CaseFile::query()->lockForUpdate()->findOrFail($case->id);
            $record = $case->alternatives()->whereNull('archived_at')->lockForUpdate()->findOrFail($alternative);
            abort_unless($record->version === (int) $data['version'], 409, 'La alternativa cambió. Recarga antes de guardar.');
            $database = $case->inputs()->where('key', 'like', "alt.{$record->code}.%")->get()->keyBy('key');
            $values = [];
            foreach ($data['fields'] ?? [] as $key => $input) {
                $value = ($input['nature'] ?? null) === 'pending' ? null : ($input['value'] ?? null);
                $values[$key] = $value;
                if (in_array($key, ['life', 'fiscal_life', 'days', 'annual_portions'], true) && $value !== null && ((float) $value !== (float) (int) $value || (float) $value < 1 || ($key === 'days' && $value > 366) || (in_array($key, ['life', 'fiscal_life'], true) && $value > 100))) {
                    throw ValidationException::withMessages(["fields.$key.value" => 'Ingresa un entero positivo en el rango correspondiente.']);
                }
                if ($key==='exit_tax_rule' && $value!==null && !in_array((float)$value,[0.,1.],true)) {
                    throw ValidationException::withMessages(["fields.$key.value"=>'Usa 0 si no aplica impuesto de retiro o 1 si grava la ganancia.']);
                }
                $item=$database->get("alt.{$record->code}.$key") ?? $case->inputs()->create([
                    'key'=>"alt.{$record->code}.$key",'label'=>Alternative::fields()[$key][0],
                    'unit'=>Alternative::fields()[$key][1],'dependency'=>Alternative::fields()[$key][2],
                ]);
                $ledgerSource = $item->ledger_source;
                if (array_key_exists('ledger_account',$input)) {
                    Gate::authorize('bookRead',$case);
                    $ledgerSource = null;
                    if (isset($input['ledger_account'])) {
                        abort_unless(in_array($key,Alternative::LEDGER_COSTS,true),422);
                        $account = $case->accounts()->where('group','expense')->where('active',true)->findOrFail($input['ledger_account']);
                        if (!isset($input['ledger_factor']) || blank($input['note'] ?? null)) {
                            throw ValidationException::withMessages(["fields.$key.ledger_factor"=>'Indica el factor anual y justifica la atribución.']);
                        }
                        $ledgerSource = ['account_id'=>$account->id,'factor'=>bcadd($input['ledger_factor'],'0',6)];
                    }
                }
                $valueBefore = $item->value === null ? null : (float) $item->value;
                $nature = $value === null && $ledgerSource === null ? 'pending' : ($input['nature'] ?? 'estimated');
                $sources = $item->sourceIdsForUpdate($case, $request->user(), $input['sources'] ?? []);
                if ($ledgerSource != $item->ledger_source || $valueBefore !== ($value === null ? null : (float) $value) || $item->nature !== $nature
                    || $item->effective_on?->toDateString() !== ($input['date'] ?? null) || $item->note !== ($input['note'] ?? null)
                    || $item->evidence()->pluck('evidence.id')->sort()->values()->all() !== collect($sources)->map(fn ($id) => (int) $id)->sort()->values()->all()) {
                    $item->update(['ledger_source'=>$ledgerSource,'value' => $value, 'effective_on' => $input['date'] ?? null, 'nature' => $nature, 'note' => $input['note'] ?? null, 'version' => $item->version + 1]);
                    $item->evidence()->syncWithPivotValues($sources, ['case_id' => $case->id, 'confirms' => $item->label]);
                }
            }
            $valueFor = fn ($key) => array_key_exists($key, $values) ? $values[$key] : $database->get("alt.{$record->code}.$key")?->value;
            foreach ([['book_residual', 'asset_cost'], ['recovery', 'working_capital'], ['baseline_loss', 'baseline_kg'], ['pilot_loss', 'pilot_kg']] as [$first,$second]) {
                if ($valueFor($first) !== null && $valueFor($second) !== null && (float) $valueFor($first) > (float) $valueFor($second)) {
                    throw ValidationException::withMessages(["fields.$first.value" => Alternative::fields()[$first][0].' no puede superar '.mb_strtolower(Alternative::fields()[$second][0]).'.']);
                }
            }
            foreach ($data['checks'] ?? [] as $key => $check) {
                if ($check['state'] !== 'pending' && (! isset($check['date']) || blank($check['note'] ?? null) || ($case->scope === 'real' && ! isset($check['evidence_id'])))) {
                    throw ValidationException::withMessages(["checks.$key.state" => 'Documenta fecha, justificación y respaldo para resolver el criterio.']);
                }
                $record->checks()->where('criterion', $key)->update(['state' => $check['state'], 'checked_on' => $check['date'] ?? null,
                    'note' => $check['note'] ?? null, 'evidence_id' => $check['evidence_id'] ?? null, 'user_id' => $request->user()->id]);
            }
            $record->update(['name' => $data['name'], 'package' => $data['package'], 'zero_baseline'=>$data['zero_baseline'] ?? $record->zero_baseline, 'version' => $record->version + 1]);
            $case->audit($request->user()->id, 'alternativa.versionada', $record, ['version' => $record->version]);
        });

        return redirect()->route('investment.index', [$case,'decision'=>$case->alternatives()->findOrFail($alternative)->decision_id])->with('status', 'Opción guardada. Las evaluaciones anteriores conservan sus datos.');
    }

    public function store(Request $request, CaseFile $case, GuardarCorrida $service)
    {
        Gate::authorize('evaluate', $case);
        $data = $request->validate([
            'decision_id'=>'nullable|integer', 'name' => 'required|string|max:100', 'period_id' => 'nullable|integer', 'years' => 'required|integer|min:1|max:50',
            'rate' => 'required|numeric|between:-70,300', 'rate_basis' => 'required|in:real,nominal_effective,nominal_compounded',
            'inflation' => 'nullable|required_unless:rate_basis,real|numeric|between:-70,300', 'compounds' => 'nullable|required_if:rate_basis,nominal_compounded|integer|min:1|max:365',
            'tax_rate' => 'nullable|numeric|between:0,100', 'perspective' => 'required|in:economic,cash',
        ]);
        $rate = (float) $data['rate'] / 100;
        if ($data['rate_basis'] === 'nominal_compounded') {
            $rate = expm1($data['compounds'] * log1p($rate / $data['compounds']));
        }
        if ($data['rate_basis'] !== 'real') {
            $rate = (1 + $rate) / (1 + (float) $data['inflation'] / 100) - 1;
        }
        if ($rate < -.7 || $rate > 3.) {
            throw ValidationException::withMessages(['rate' => 'La tasa real equivalente debe quedar entre −70 % y 300 %.']);
        }
        $settings = [
            'name' => $data['name'], 'decision_id'=>$data['decision_id'] ?? null, 'period_id' => $data['period_id'] ?? null, 'rate' => round($rate, 12), 'years' => (int) $data['years'],
            'rate_basis' => $data['rate_basis'], 'entered_rate' => (float) $data['rate'], 'inflation' => $data['inflation'] ?? null, 'compounds' => $data['compounds'] ?? null,
            'tax_rate' => isset($data['tax_rate']) ? (float) $data['tax_rate'] / 100 : null, 'perspective' => $data['perspective'],
            'demo_tax_convention' => $case->scope === 'demo',
        ];
        $run = $service->base($case, $settings, $request->user()->id);

        return redirect()->route('investment.compare', [$case, $run])->with('status', 'Corrida guardada con sus entradas y fuentes.');
    }

    public function compare(CaseFile $case, ?int $run = null)
    {
        if (! \App\Support\BusinessWorkspace::technical() && request()->user()->can('posManage',$case) && !request()->user()->can('evaluate',$case)) {
            $issued = $case->reports()->where('audience','defense')->select('run_id');
            $runs = $case->runs()->with('scenarioVersion')->whereIn('id',$issued)->latest('id')->limit(30)->get();
            $selected = $run === null ? $runs->first() : $case->runs()->with('scenarioVersion')->whereIn('id',$issued)->findOrFail($run);
            $summary = $selected ? app(\App\Services\Informes\ReportService::class)->defense($selected) : null;
            $approval = $selected ? DB::table('investment_approvals')->where('case_id',$case->id)->where('run_id',$selected->id)->first() : null;

            return view('inversion.management', compact('case','runs','selected','summary','approval'));
        }
        $runs = $case->runs()->with('scenarioVersion')->latest('id')->limit(30)->get();
        $selected = $run === null ? $runs->first() : $case->runs()->with('scenarioVersion')->findOrFail($run);
        $indicators = $selected ? $selected->indicators()->get()->keyBy('alternative') : collect();
        $annual = $selected ? $selected->annualRows()->get()->groupBy('alternative') : collect();
        $original = $selected ? $case->runs()->find($selected->scenarioVersion->snapshot['settings']['origin'] ?? 0) : null;

        $criterion=$selected?->comparison['criterion'] ?? 'vpn_before';
        $ordered=$selected ? ($selected->scenarioVersion->snapshot['order'] ?? collect($selected->scenarioVersion->snapshot['alternatives'])->sortBy('id')->keys()->all()) : [];
        $metric=fn($data)=>match($criterion) {
            'cost'=>$data['cost']['caue'] ?? $data['before']['caue'] ?? null,
            'vpn_after'=>$data['after']['vpn'] ?? null,
            default=>$data['before']['vpn'] ?? null,
        };
        $graphSeries=[];
        if ($original) {
            $old=$original->indicators()->get()->keyBy('alternative');
            $graphSeries[]=['label'=>'Original','values'=>array_map(fn($code)=>$metric($old->get($code)?->data ?? []),$ordered)];
        }
        if ($selected) $graphSeries[]=['label'=>$original ? 'Simulado' : 'Calculado','values'=>array_map(fn($code)=>$metric($indicators->get($code)?->data ?? []),$ordered)];
        $replacements=$selected ? $selected->replacements()->with(['evidence' => fn ($query) => $query->visibleTo(request()->user(), $case)])->get() : collect();
        $files=$case->evidence()->visibleTo(request()->user(), $case)->orderBy('title')->get();
        $approval=$selected ? DB::table('investment_approvals')->where('case_id',$case->id)->where('run_id',$selected->id)->first() : null;
        return view('inversion.compare',compact('case','runs','selected','indicators','annual','original','replacements','files','graphSeries','approval'));
    }

    public function approve(Request $request,CaseFile $case,int $run)
    {
        Gate::authorize('posManage',$case);
        $saved=$case->runs()->with('scenarioVersion')->findOrFail($run);
        if (! \App\Support\BusinessWorkspace::technical()) {
            abort_unless($case->reports()->where('run_id',$saved->id)->where('audience','defense')->exists(),409,'Análisis debe emitir la recomendación antes de registrarla.');
        }
        $options=array_keys($saved->scenarioVersion->snapshot['alternatives'] ?? []);
        $data=$request->validate(['alternative'=>['required',Rule::in($options)],
            'decision'=>'required|in:approve,hold,reject','reason'=>'required|string|min:10|max:1000']);
        DB::transaction(function() use($case,$saved,$data,$request){
            CaseFile::query()->lockForUpdate()->findOrFail($case->id);
            abort_if(DB::table('investment_approvals')->where('run_id',$saved->id)->exists(),409,
                'La corrida ya tiene una decisión registrada. Guarda una nueva versión para revisarla.');
            DB::table('investment_approvals')->insert($data+['case_id'=>$case->id,'run_id'=>$saved->id,
                'user_id'=>$request->user()->id,'created_at'=>now()]);
            $case->audit($request->user()->id,'inversion.decision_gerencia',$saved,$data);
        },3);
        return back()->with('status','Decisión de gerencia guardada para esta versión.');
    }

    public function sensitivity(Request $request, CaseFile $case, int $run, GuardarCorrida $service)
    {
        Gate::authorize('evaluate', $case);
        $data = $request->validate([
            'name' => 'required|string|max:100', 'benefit_change' => 'nullable|numeric|between:-100,300',
            'tariff_change' => 'nullable|numeric|between:-100,300', 'investment_change' => 'nullable|numeric|between:-100,300',
        ]);
        $changes = ['name' => $data['name']];
        foreach (['benefit_change', 'tariff_change', 'investment_change'] as $field) {
            $changes[$field] = (float) ($data[$field] ?? 0) / 100;
        }
        $saved = $service->sensitivity($case, $case->runs()->findOrFail($run), $changes, $request->user()->id);

        return redirect()->route('investment.compare', [$case, $saved])->with('status', 'Sensibilidad guardada como corrida independiente.');
    }

    public function replacement(Request $request, CaseFile $case, int $run, CompararAlternativas $service)
    {
        Gate::authorize('evaluate', $case);
        $run = $case->runs()->with('scenarioVersion')->findOrFail($run);
        $data = $request->validate(['title'=>'nullable|string|max:150',
            'evidence_id'=>['nullable','integer',Evidence::visibleRule($case, request()->user())],
            'investment' => 'required|numeric|min:0|max:9999999999', 'current_value' => 'nullable|numeric|min:0|max:9999999999',
            'next_value' => 'nullable|required_with:current_value|numeric|min:0|max:9999999999', 'next_cost' => 'nullable|required_with:current_value|numeric|min:0|max:9999999999',
            'rows' => 'required|array|min:1|max:50', 'rows.*.cost' => 'nullable|numeric|min:0|max:9999999999', 'rows.*.resale' => 'nullable|numeric|min:0|max:9999999999']);
        $rows=array_filter($data['rows'],fn($row)=>isset($row['cost']) || isset($row['resale']));
        if (!$rows || array_keys($rows)!==range(0,count($rows)-1) || collect($rows)->contains(fn($row)=>!isset($row['cost'],$row['resale']))) {
            throw ValidationException::withMessages(['rows' => 'Completa operación y rescate de cada año consecutivo.']);
        }
        $rate = (float) $run->scenarioVersion->rate;
        $result = $service->life((float) $data['investment'], $rate, array_column($rows, 'cost'), array_column($rows, 'resale'));
        if (isset($data['current_value'])) {
            $result['keep'] = (float) $data['current_value'] * (1 + $rate) - (float) $data['next_value'] + (float) $data['next_cost'];
        }

        $inputs=array_replace($data,['rows'=>array_values($rows)]);
        $hash=hash('sha256',json_encode($inputs,JSON_THROW_ON_ERROR));
        $run->replacements()->firstOrCreate(['fingerprint'=>$hash],[
            'case_id'=>$case->id,'user_id'=>$request->user()->id,'title'=>$data['title'] ?? 'Vida económica',
            'evidence_id'=>$data['evidence_id'] ?? null,'inputs'=>$inputs,'results'=>$result,
        ]);
        return redirect()->route('investment.compare',[$case,$run])->with('status','Análisis de reemplazo guardado en esta evaluación.');
    }
}
