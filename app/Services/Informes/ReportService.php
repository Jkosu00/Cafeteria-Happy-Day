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

    public function metricsFor(Run $run,array $score): array
    {
        return match($run->comparison['criterion'] ?? 'vpn_before'){
            'cost'=>['caue'=>$score['cost']['caue'] ?? $score['before']['caue'] ?? null],
            'vpn_after'=>$score['after'] ?? [],
            default=>$score['before'] ?? [],
        };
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
        foreach (['opening','sales','inventory','liquidity','rate',...(($run->comparison['criterion'] ?? 'vpn_before')==='vpn_after' ? ['tax'] : [])] as $key) {
            if (! ($snapshot['general'][$key]['supported'] ?? false)) {
                $messages[] = 'Completa dos fuentes independientes para '.($snapshot['general'][$key]['label'] ?? $key).'.';
            }
        }
        $criterion=$run->comparison['criterion'] ?? 'vpn_before';
        $effectiveRate = $snapshot['settings']['entered_rate'] ?? 100 * $scenario->rate;
        if (abs($effectiveRate-(float)($snapshot['general']['rate']['value'] ?? 0))>1e-7 || ($criterion==='vpn_after' && ($scenario->tax_rate===null || abs((float)$scenario->tax_rate*100-(float)($snapshot['general']['tax']['value'] ?? 0))>1e-7))) {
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
            $metrics=$this->metricsFor($run,$data);
            if (!isset($metrics[$criterion==='cost' ? 'caue' : 'vpn'])) {
                $messages[]=$alt['name'].' está por completar para este criterio.';
                continue;
            }
            if (!($alt['zero_baseline'] ?? ($code==='R' && (float)$alt['reference_budget']===0.))) {
                $needed=FlujoIncremental::COST_FIELDS;
                if (($alt['fields']['investment']['value'] ?? null)===null) {
                    $needed=[...array_diff($needed,['investment']),'purchase_price','installation','initial_other'];
                }
                if ($scenario->perspective==='cash') $needed=array_diff($needed,['opportunity']);
                if ($criterion!=='cost') {
                    if (!empty($alt['savings'])) {
                        if (($alt['savings']['nature'] ?? null)!=='documented' || empty($alt['savings']['evidence'])) {
                            $messages[]=$alt['name'].' requiere medición o registro documentado del ahorro.';
                        }
                    } else {
                        $needed=[...$needed,...($data['breakdown']['measurement'] ? ['baseline_kg','baseline_loss','pilot_kg','pilot_loss','annual_kg','avoidable_kg_cost'] : ['benefit'])];
                    }
                }
                if ($criterion==='vpn_after') {
                    if (empty($alt['assets'])) $needed=[...$needed,'asset_cost','book_residual','life','fiscal_life'];
                    if (isset($alt['fields']['exit_tax_rule']['value'])) $needed[]='exit_tax_rule';
                    if ((float)($alt['fields']['exit_tax_rule']['value'] ?? 0)===1.) $needed[]='fiscal_book_exit';
                }
                if (collect($alt['assets'] ?? [])->contains(fn($asset)=>$asset['evidence']===null)) {
                    $messages[]=$alt['name'].' requiere respaldo de clasificación y costo por partida.';
                }
                $unverified=array_filter($needed,fn($field)=>!($alt['fields'][$field]['supported'] ?? false));
                if ($unverified) $messages[]=$alt['name'].' requiere una ficha de costos con fuentes independientes para '.
                    implode(', ',array_map(fn($field)=>Alternative::fields()[$field][0],$unverified)).'.';
            }
            foreach (array_keys(self::METRICS) as $indicatorKey) {
                if (!isset($metrics[$indicatorKey])) {
                    continue;
                }
                $review = $controls->get("$code.$indicatorKey");
                if (! $review?->within_tolerance || $review->user_id === $run->user_id || ! $review->evidence) {
                    $messages[] = "$code · ".self::METRICS[$indicatorKey][0].' requiere memoria independiente dentro de tolerancia.';
                }
            }
        }

        return array_values(array_unique($messages));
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
        $controls = $this->controls($run)->map(fn ($control) => ['alternative' => $control->alternative, 'indicator' => $control->indicator,
            'manual' => (float) $control->manual, 'difference' => (float) $control->difference, 'within' => $control->within_tolerance,
            'procedure' => $control->procedure, 'annex' => $control->evidence_id, 'reviewer' => $control->user_id])->all();
        $indicators = $run->indicators()->get()->mapWithKeys(fn ($indicator) => [$indicator->alternative => $indicator->data])->all();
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
            if ($source=$alternative['savings']['evidence'] ?? null) $annexes->put($source['id'],$source);
            foreach ($alternative['fields'] as $input) {
                foreach ($input['sources'] as $source) {
                    $annexes->put($source['id'], $source);
                }
            }
            foreach ($alternative['assets'] ?? [] as $asset) {
                if ($source = $asset['evidence']) {
                    $annexes->put($source['id'], $source);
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
            $annexes->put($file->id, ['id' => $file->id, 'title' => $file->title, 'locator' => $file->locator, 'origin' => $file->origin, 'sha256' => $file->sha256]);
        }

        return ['source' => $snapshot, 'comparison' => $run->comparison, 'engine' => $run->engine_version, 'run' => $run->id, 'run_hash' => $run->fingerprint,
            'indicators' => $indicators, 'annual' => $annual, 'controls' => $controls, 'replacements'=>$replacements, 'annexes' => $annexes->sortKeys()->values()->all(), 'blockers' => $blockers];
    }
}
