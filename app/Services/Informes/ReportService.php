<?php

namespace App\Services\Informes;

use App\Models\CaseFile;
use App\Models\Alternative;
use App\Models\PeriodCost;
use App\Services\Inversion\FlujoIncremental;
use App\Models\Report;
use App\Models\Run;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ReportService
{
    public const METRICS = ['vpn' => ['VPN', 'USD', .01], 'tir' => ['TIR', 'puntos porcentuales', .01], 'caue' => ['CAUE', 'USD/año', .01], 'bc' => ['B/C', 'razón', .001]];

    public function options(Run $run): array
    {
        return collect($run->scenarioVersion->snapshot['alternatives'])->sortBy('id')->map(fn($option)=>$option['name'])->all();
    }

    public function metricsFor(Run $run,array $score,string $code): array
    {
        $rows = [];
        $legacyAfter = version_compare($run->engine_version,'2.1.0','<') && ($run->comparison['criterion'] ?? null)==='vpn_after';
        foreach (['before'=>'Antes de impuesto','after'=>'Después de impuesto'] as $basis=>$title) {
            $data = $score[$basis] ?? null;
            foreach (self::METRICS as $key=>[$label,$unit,$tolerance]) {
                $id = $basis===($legacyAfter ? 'after' : 'before') ? $key : $key.'_'.$basis;
                $value = $data[$key] ?? null;
                if ($basis==='before' && $key==='caue') $value ??= $score['cost']['caue'] ?? null;
                $rows[$id] = ['label'=>"$label · $title",'unit'=>$unit,'tolerance'=>$tolerance,'value'=>$value,
                    'status'=>$value!==null ? 'numeric' : ($data!==null && in_array($key,['tir','bc'],true) ? 'indeterminate' : 'missing')];
            }
        }
        $alternatives = $run->scenarioVersion->snapshot['alternatives'];
        foreach ($run->comparison['deltas'] ?? [] as $delta) {
            if ($delta['target']!==$code) continue;
            if (collect([$code,$delta['base']])->contains(fn ($option)=>in_array('fail',array_column($alternatives[$option]['checks'] ?? [],'state'),true))) continue;
            foreach (['before'=>'Antes de impuesto','after'=>'Después de impuesto'] as $basis=>$title) {
                $increment = $delta['incremental'][$basis] ?? null;
                if ($increment===null) continue;
                $order = $increment['direction']===1 ? [$code,$delta['base']] : [$delta['base'],$code];
                $rows["vpn_delta_{$basis}:".$delta['base']] = [
                    'label'=>"ΔVPN {$order[0]} − {$order[1]} · $title",'unit'=>'USD','tolerance'=>.01,
                    'value'=>$increment['vpn'],'status'=>'numeric',
                ];
                $rows["tir_delta_{$basis}:".$delta['base']] = [
                    'label'=>"TIR incremental {$order[0]} − {$order[1]} · $title",'unit'=>'puntos porcentuales','tolerance'=>.01,
                    'value'=>$increment['tir'],'status'=>$increment['tir']===null ? 'indeterminate' : 'numeric',
                ];
            }
        }
        return $rows;
    }

    public function controls(Run $run)
    {
        return $run->controls()->with(['evidence','reviewer:id,name'])->latest('id')->get()
            ->unique(fn ($control) => $control->alternative.'.'.$control->indicator)->values();
    }

    public function blockers(CaseFile $case, Run $run): array
    {
        $messages = [];
        $scenario = $run->scenarioVersion;
        if (version_compare($run->engine_version,'2.1.0','<')) {
            $messages[] = 'Genera una corrida vigente con flujos incrementales para la verificación completa.';
        }
        $snapshot = $scenario->snapshot;
        $period = $scenario->period;
        if ($case->scope !== 'real') {
            $messages[] = 'La demostración tiene alcance académico.';
        }
        if (! $period || $period->status !== 'closed' || $period->review_required || $period->revision !== $scenario->period_revision) {
            $messages[] = 'Se requiere un periodo cerrado en la misma revisión de la corrida.';
        }
        if (! $snapshot['company']['letter']) {
            $messages[] = 'Adjunta una carta de autorización firmada y fechada y calcula una corrida nueva.';
        }
        if (! $snapshot['company']['team']) {
            $messages[] = 'Completa la ficha de equipo y calcula una corrida nueva.';
        }
        if ($run->comparison['pending'] || (! $run->comparison['winner'] && count($run->comparison['ties']) < 2)) {
            $messages[] = 'Resuelve la factibilidad y establece una decisión entre alternativas admisibles.';
        }
        foreach (['benefit_change', 'tariff_change', 'investment_change'] as $field) {
            if ((float) ($snapshot['settings'][$field] ?? 0) !== 0.) {
                $messages[] = 'La sensibilidad corresponde a un escenario de simulación.';
                break;
            }
        }
        foreach (['opening','sales','inventory','liquidity','rate','tax'] as $key) {
            if (! ($snapshot['general'][$key]['supported'] ?? false)) {
                $messages[] = 'Completa dos fuentes independientes para '.($snapshot['general'][$key]['label'] ?? $key).'.';
            }
        }
        $effectiveRate = $snapshot['settings']['entered_rate'] ?? 100 * $scenario->rate;
        if (abs($effectiveRate-(float)($snapshot['general']['rate']['value'] ?? 0))>1e-7 || ($scenario->tax_rate===null || abs((float)$scenario->tax_rate*100-(float)($snapshot['general']['tax']['value'] ?? 0))>1e-7)) {
            $messages[] = 'La TMAR y el impuesto de la corrida deben coincidir con los supuestos respaldados.';
        }
        if ($decisionInfo=$snapshot['decisionInfo'] ?? null) {
            $decision=$case->decisions()->find($decisionInfo['id']);
            if (!$decision || $decision->only(['id','title','required_service','criterion','reference_code'])!=$decisionInfo
                || $decision->alternatives()->whereNull('archived_at')->count()!==count($snapshot['alternatives'])) {
                $messages[]='La decisión u opciones cambiaron. Prepara una evaluación vigente.';
            }
        }
        if ($periodCost=$snapshot['periodCost'] ?? null) {
            $current=PeriodCost::where('case_id',$case->id)->find($periodCost['id']);
            if (!$current || $current->updated_at->toISOString()!==$periodCost['updated_at']) $messages[]='La ficha de costos del periodo cambió.';
        }
        $activeVersions = $case->inputs()->pluck('version', 'id');
        $alternativeVersions = $case->alternatives()->pluck('version', 'code');
        $controls = $this->controls($run)->keyBy(fn ($item) => $item->alternative.'.'.$item->indicator);
        foreach ($snapshot['general'] as $item) {
            if ((int) $activeVersions->get($item['id']) !== $item['version']) {
                $messages[] = 'Hay datos generales modificados después de esta corrida.';
                break;
            }
        }
        foreach ($run->indicators()->get() as $indicator) {
            $code = $indicator->alternative;
            $alt = $snapshot['alternatives'][$code];
            if ((int) $alternativeVersions->get($code) !== $alt['version']) {
                $messages[] = "$code tiene una revisión posterior a la corrida.";
            }
            foreach ($alt['fields'] as $item) {
                if ((int) $activeVersions->get($item['id']) !== $item['version']) {
                    $messages[] = "$code tiene datos actualizados después de la corrida.";
                    break;
                }
            }
            $data=$indicator->data;
            if (in_array('fail',array_column($alt['checks'],'state'),true)) continue;
            $metrics=$this->metricsFor($run,$data,$code);
            if (!($alt['zero_baseline'] ?? ($code==='R' && (float)$alt['reference_budget']===0.))) {
                $needed=FlujoIncremental::COST_FIELDS;
                if (($alt['fields']['investment']['value'] ?? null)===null) {
                    $needed=[...array_diff($needed,['investment']),'purchase_price','installation','initial_other'];
                }
                if ($scenario->perspective==='cash') $needed=array_diff($needed,['opportunity']);
                if (!empty($alt['savings'])) {
                    if (($alt['savings']['nature'] ?? null)!=='documented' || !$this->hasIndependentEvidence($alt['savings'])) {
                        $messages[]=$alt['name'].' requiere dos fuentes independientes para el ahorro documentado.';
                    }
                } else {
                    $needed=[...$needed,...(!empty($data['breakdown']['measurement']) ? ['baseline_kg','baseline_loss','pilot_kg','pilot_loss','annual_kg','avoidable_kg_cost'] : ['benefit'])];
                }
                if (empty($alt['assets'])) $needed=[...$needed,'asset_cost','book_residual','life','fiscal_life'];
                if (isset($alt['fields']['exit_tax_rule']['value'])) $needed[]='exit_tax_rule';
                if ((float)($alt['fields']['exit_tax_rule']['value'] ?? 0)===1.) $needed[]='fiscal_book_exit';
                if (collect($alt['assets'] ?? [])->contains(fn($asset)=>!$this->hasIndependentEvidence($asset))) {
                    $messages[]=$alt['name'].' requiere dos fuentes independientes para la clasificación y costo de cada partida.';
                }
                $unverified=array_filter($needed,fn($field)=>!($alt['fields'][$field]['supported'] ?? false));
                if ($unverified) $messages[]=$alt['name'].' requiere una ficha de costos con fuentes independientes para '.
                    implode(', ',array_map(fn($field)=>Alternative::fields()[$field][0],$unverified)).'.';
            }
            foreach ($metrics as $indicatorKey=>$metric) {
                $label = $code.' · '.$metric['label'];
                if ($metric['status']==='missing') {
                    $messages[] = "$label requiere completar el cálculo.";
                    continue;
                }
                $review = $controls->get("$code.$indicatorKey");
                if (!$review?->within_tolerance || $review->user_id===$run->user_id || !$review->evidence
                    || (bool)$review->indeterminate !== ($metric['status']==='indeterminate')) {
                    $messages[] = "$label requiere memoria independiente dentro de tolerancia o justificación de indeterminación.";
                }
            }
        }

        return array_values(array_unique($messages));
    }

    private function hasIndependentEvidence(array $record): bool
    {
        $sources = collect([$record['evidence'] ?? null, $record['corroborating_evidence'] ?? null])
            ->filter(fn ($source) => $source && filled($source['date'] ?? null) && filled($source['origin'] ?? null)
                && filled($source['sha256'] ?? null)
                && !in_array($source['kind'], ['letter', 'manual', 'other'], true));

        return $sources->pluck('kind')->unique()->count() === 2
            && $sources->pluck('origin')->map(fn ($origin) => mb_strtolower(trim($origin)))->unique()->count() === 2
            && $sources->pluck('sha256')->unique()->count() === 2;
    }

    public function issue(CaseFile $case, Run $run, string $state, string $audience, int $actor): Report
    {
        return DB::transaction(function () use ($case, $run, $state, $audience, $actor) {
            CaseFile::query()->lockForUpdate()->findOrFail($case->id);
            if ($periodId = $run->scenarioVersion->period_id) {
                $case->periods()->lockForUpdate()->findOrFail($periodId);
            }
            $blockers = $this->blockers($case, $run);
            if ($state === 'verified' && $blockers) {
                throw ValidationException::withMessages(['report' => $blockers]);
            }
            $snapshot = $audience === 'defense' ? $this->defense($run) : $this->internal($run, $blockers);
            $hash = hash('sha256', json_encode([$run->fingerprint, $state, $audience, $snapshot], JSON_THROW_ON_ERROR));
            $report = $case->reports()->firstOrCreate(['fingerprint' => $hash],
                ['user_id' => $actor, 'run_id' => $run->id, 'state' => $state, 'audience' => $audience, 'snapshot' => $snapshot]);
            if ($report->wasRecentlyCreated) {
                $case->audit($actor, 'informe.emitido', $report, ['estado' => $state, 'audiencia' => $audience]);
            }

            return $report;
        }, 3);
    }

    public function defense(Run $run): array
    {
        $scenario = $run->scenarioVersion;
        $scores = $run->indicators()->get()->keyBy('alternative');
        $rows = [];
        foreach ($this->options($run) as $code=>$name) {
            if (! isset($scores[$code])) {
                continue;
            }
            $data = $scores[$code]->data;
            $rows[$code] = ['name' => $name, 'before' => $this->publicMetrics($data['before']), 'after' => $this->publicMetrics($data['after']),
                'missing' => array_column($data['missing'], 'label'), 'checks' => array_column($scenario->snapshot['alternatives'][$code]['checks'], 'state'),
                'annual_portion' => $data['breakdown']['portion_cost'],'cost'=>$this->publicMetrics($data['cost'] ?? null)];
        }

        return ['alternatives' => $rows, 'run' => $run->id, 'rate' => (float) $scenario->rate, 'years' => $scenario->years,
            'perspective' => $scenario->perspective,'criterion'=>$run->comparison['criterionLabel'] ?? 'Mayor VPN antes de impuestos','reference'=>$run->comparison['reference'] ?? array_key_first($rows), 'state' => $run->comparison['state'], 'winner' => $run->comparison['winner'],
            'fingerprint' => $run->fingerprint, 'scope' => $scenario->snapshot['company']['scope'], 'engine' => $run->engine_version];
    }

    private function publicMetrics(?array $data): ?array
    {
        return $data === null ? null : array_intersect_key($data, array_flip(['vpn', 'tir', 'caue', 'bc', 'monthly_threshold']));
    }

    private function internal(Run $run, array $blockers): array
    {
        $snapshot = $run->scenarioVersion->snapshot;
        $indicators = $run->indicators()->get()->mapWithKeys(fn ($indicator) => [$indicator->alternative => $indicator->data])->all();
        $metrics = collect($indicators)->map(fn ($score,$code) => $this->metricsFor($run,$score,$code));
        $controls = $this->controls($run)->map(fn ($control) => ['alternative' => $control->alternative, 'indicator' => $control->indicator,
            'application'=>$metrics->get($control->alternative)[$control->indicator]['value'] ?? null,
            'label'=>$metrics->get($control->alternative)[$control->indicator]['label'] ?? $control->indicator,
            'tolerance'=>$metrics->get($control->alternative)[$control->indicator]['tolerance'] ?? null,
            'manual' => $control->indeterminate ? null : (float)$control->manual, 'difference' => $control->indeterminate ? null : (float)$control->difference, 'within' => $control->within_tolerance,
            'procedure' => $control->procedure, 'annex' => $control->evidence_id, 'reviewer' => $control->user_id])->all();
        $annual = $run->annualRows()->get()->groupBy('alternative')->map(fn ($items) => $items->pluck('data')->all())->all();
        $annexes = collect($snapshot['company']['letter'])->keyBy('id');
        foreach ($snapshot['general'] as $input) {
            foreach ($input['sources'] as $source) {
                $annexes->put($source['id'], $source);
            }
        }
        if ($source=$snapshot['periodCost']['evidence'] ?? null) $annexes->put($source['id'],$source);
        $replacements=$run->replacements()->with('evidence')->get()->map(function($item) use($annexes){
            $source=$item->evidence?->only(['id','kind','title','origin','locator','sha256']);
            if ($source) $annexes->put($source['id'],$source);
            return $item->only(['title','inputs','results','evidence_id']);
        })->all();
        foreach ($snapshot['alternatives'] as $alternative) {
            foreach (['evidence','corroborating_evidence'] as $key) {
                if ($source=$alternative['savings'][$key] ?? null) $annexes->put($source['id'],$source);
            }
            foreach ($alternative['fields'] as $input) {
                foreach ([...$input['sources'],...($input['ledger']['sources'] ?? [])] as $source) {
                    $annexes->put($source['id'], $source);
                }
            }
            foreach ($alternative['assets'] ?? [] as $asset) {
                foreach (['evidence','corroborating_evidence'] as $key) {
                    if ($source=$asset[$key] ?? null) $annexes->put($source['id'],$source);
                }
            }
            foreach ($alternative['checks'] as $check) {
                if ($source = $check['evidence']) {
                    $annexes->put($source['id'], $source);
                }
            }
        }
        foreach ($this->controls($run) as $control) {
            $file = $control->evidence;
            if (!$file) continue;
            $annexes->put($file->id, ['id' => $file->id, 'title' => $file->title, 'locator' => $file->locator, 'origin' => $file->origin, 'sha256' => $file->sha256]);
        }

        return ['source' => $snapshot, 'comparison' => $run->comparison, 'engine' => $run->engine_version, 'run' => $run->id, 'run_hash' => $run->fingerprint,
            'indicators' => $indicators, 'annual' => $annual, 'controls' => $controls, 'replacements'=>$replacements, 'annexes' => $annexes->sortKeys()->values()->all(), 'blockers' => $blockers];
    }
}
