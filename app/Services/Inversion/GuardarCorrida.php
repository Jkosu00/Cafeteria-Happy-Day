<?php

namespace App\Services\Inversion;

use App\Models\CaseFile;
use App\Models\Period;
use App\Models\Input;
use App\Models\PeriodCost;
use App\Services\Costos\CosteoPeriodo;
use Illuminate\Validation\ValidationException;
use App\Models\Run;
use App\Models\ScenarioVersion;
use App\Services\Contabilidad\Libro;
use App\Services\Costos\CostearLote;
use Illuminate\Support\Facades\DB;

class GuardarCorrida
{
    public function __construct(private FlujoIncremental $engine, private CompararAlternativas $comparison,
        private Libro $book, private CostearLote $costing, private CosteoPeriodo $periodCost) {}

    public function base(CaseFile $case, array $settings, int $actor): Run
    {
        return DB::transaction(function () use ($case, $settings, $actor) {
            CaseFile::query()->lockForUpdate()->findOrFail($case->id);
            $period = isset($settings['period_id']) ? $case->periods()->lockForUpdate()->findOrFail($settings['period_id']) : null;
            abort_if($period && ($period->status!=='closed' || $period->review_required),409,'Selecciona un periodo cerrado con saldos vigentes.');
            $decision=isset($settings['decision_id']) ? $case->decisions()->findOrFail($settings['decision_id']) : $case->decisions()->oldest('id')->firstOrFail();
            $options=$decision->alternatives()->whereNull('archived_at')->with('checks.evidence','assets.evidence','assets.corroboratingEvidence','batch.lines','batch.events','batch.losses')->orderBy('id')->get();
            if ($options->count()<2 || !$options->contains('code',$decision->reference_code)) {
                throw ValidationException::withMessages(['decision_id'=>'Agrega al menos dos opciones activas y elige la referencia.']);
            }
            if ($decision->criterion==='vpn_after' && $settings['tax_rate']===null) {
                throw ValidationException::withMessages(['tax_rate'=>'Indica la tasa fiscal para comparar el VPN después de impuestos.']);
            }
            $settings['decision_id']=$decision->id;
            $settings['reference_code']=$decision->reference_code;
            $settings['criterion']=$decision->criterion;
            $decisionInfo=$decision->only(['id','title','required_service','criterion','reference_code']);
            $order=$options->pluck('code')->all();
            $inputs = $case->inputs()->with('evidence')->orderBy('id')->get()->keyBy('key');
            $accountIds = $inputs->filter(fn ($input) => $input->ledger_source !== null)
                ->map(fn ($input) => $input->ledger_source['account_id'])->unique()->values();
            $costLines = $period && $accountIds->isNotEmpty()
                ? DB::table('lines as l')->join('entries as e','e.id','=','l.entry_id')
                    ->join('accounts as a','a.id','=','l.account_id')
                    ->leftJoin('movements as m','m.id','=','e.movement_id')
                    ->where('l.case_id',$case->id)->where('e.period_id',$period->id)
                    ->where('e.status','published')->where('e.kind','<>','opening')->where('a.group','expense')
                    ->whereIn('l.account_id',$accountIds)->orderBy('l.id')
                    ->selectRaw('l.account_id,a.code,l.id as line_id,e.id as entry_id,m.id as movement_id,m.evidence_id,l.debit-l.credit as amount')
                    ->get()->groupBy('account_id')
                : collect();
            $ledgerEvidence = $case->evidence()->whereIn('id',$costLines->flatten(1)->pluck('evidence_id')->filter()->unique())
                ->get()->keyBy('id');
            $alternatives = [];
            foreach ($options as $alternative) {
                $fields = $inputs->filter(fn ($input) => str_starts_with($input->key, "alt.{$alternative->code}."))
                    ->mapWithKeys(fn ($input) => [substr($input->key, strrpos($input->key, '.') + 1) => $this->record($input)])->all();
                $mappedCosts = [];
                foreach ($fields as $key => &$field) {
                    $mapping = $inputs->get("alt.{$alternative->code}.$key")->ledger_source;
                    if (!$mapping) continue;
                    if ($alternative->zero_baseline) {
                        throw ValidationException::withMessages(['period_id'=>'Una referencia de impacto cero no puede incorporar costos del mayor.']);
                    }
                    $account = $mapping['account_id'];
                    if (in_array($account,$mappedCosts,true) && $key !== 'annual_base_cost') {
                        throw ValidationException::withMessages(['period_id'=>'Una cuenta de gasto se repite entre costos recurrentes de la misma alternativa.']);
                    }
                    if ($key !== 'annual_base_cost') $mappedCosts[] = $account;
                    $lines = $costLines->get($account,collect());
                    $field['ledger'] = $this->ledgerTrace($period,$mapping,$lines);
                    $field['ledger']['sources'] = $lines->pluck('evidence_id')->unique()->map(fn ($id) => $ledgerEvidence->get($id))
                        ->filter()->map(fn ($file) => $this->attachment($file))->values()->all();
                    $field['ledger']['captured_value'] = $field['value'];
                    $field['value'] = $field['ledger']['value'];
                    $field['supported'] = $field['ledger']['value'] !== null && $inputs->get("alt.{$alternative->code}.$key")->supported(derived:true);
                }
                unset($field);
                $checks = $alternative->checks->keyBy('criterion')->map(fn ($check) => [
                    'state' => $check->state, 'evidence' => $check->evidence ? $this->attachment($check->evidence) : null, 'note' => $check->note,
                    'date' => $check->checked_on?->toDateString(), 'reviewer' => $check->user_id,
                ])->all();
                $batch = null;
                if ($alternative->batch) {
                    $stats = $this->costing->execute($alternative->batch);
                    $batch = [
                        'id' => $alternative->batch->id, 'code' => $alternative->batch->code, 'unit' => $stats['unit'], 'loss_kg' => $stats['lossKg'],
                        'storage_kg' => $stats['storageKg'], 'storage_cost' => $stats['storageCost'], 'coverage' => $stats['coverage'],
                        'lines' => $alternative->batch->lines->map(fn ($line) => ['id' => $line->id, 'source' => $line->evidence_id, 'concept' => $line->concept, 'cost' => $line->quantity * $line->unit_cost])->all(),
                    ];
                }
                $savings=$alternative->savings;
                foreach (['evidence','corroborating_evidence'] as $sourceKey) {
                    if (empty($savings[$sourceKey.'_id'])) continue;
                    $support=$case->evidence()->find($savings[$sourceKey.'_id']);
                    $savings[$sourceKey]=$support ? $this->attachment($support) : null;
                }
                $alternatives[$alternative->code] = [
                    'savings'=>$savings,'zero_baseline'=>$alternative->zero_baseline,
                    'id' => $alternative->id, 'name' => $alternative->name, 'package' => $alternative->package, 'version' => $alternative->version,
                    'reference_budget' => $alternative->reference_budget === null ? null : (float) $alternative->reference_budget,
                    'fields' => $fields, 'checks' => $checks, 'batch' => $batch,
                    'assets' => $alternative->assets->map(fn ($asset) => [
                        'name' => $asset->name, 'classification' => $asset->classification, 'cost' => (float) $asset->cost,
                        'residual' => $asset->residual === null ? null : (float) $asset->residual, 'life' => $asset->life, 'fiscal_life' => $asset->fiscal_life,
                        'policy' => $asset->policy, 'evidence' => $asset->evidence ? $this->attachment($asset->evidence) : null,
                        'corroborating_evidence' => $asset->corroboratingEvidence ? $this->attachment($asset->corroboratingEvidence) : null,
                    ])->all(),
                ];
            }
            $accounting=null;
            $periodCost=null;
            if ($period) {
                $sheet = $this->book->worksheet($case, $period);
                $periodCost=$this->periodCost->snapshot(PeriodCost::where('case_id',$case->id)->where('period_id',$period->id)->with('period','evidence')->first());
                $accounting = array_diff_key($sheet, ['rows' => true]) + [
                    'period' => $period->label(), 'revision' => $period->revision, 'entries' => $period->entries()->where('status', 'published')->count()];
            }
            $documents = $case->evidence()->where('kind', 'letter')->whereNotNull('document_date')->get()->map(fn ($evidence) => $this->attachment($evidence))->all();
            $general = $inputs->toBase()->only(['rate', 'tax', 'opening', 'sales', 'inventory', 'liquidity', 'capacity', 'avoidable'])->map(fn ($input) => $this->record($input))->all();
            $company = ['company' => $case->company, 'activity' => $case->activity, 'process' => $case->process, 'decision' => $decision->title, 'team' => $case->team,
                'scope' => $case->scope, 'letter' => $documents];
            $settings['period_id'] = $period?->id;
            $settings['period_revision'] = $period?->revision;

            return $this->persist($case, $settings, compact('alternatives','accounting','company','general','decisionInfo','order','periodCost'), $actor);
        }, 3);
    }

    public function sensitivity(CaseFile $case, Run $original, array $changes, int $actor): Run
    {
        return DB::transaction(function () use ($case, $original, $changes, $actor) {
            CaseFile::query()->lockForUpdate()->findOrFail($case->id);
            $snapshot = $original->scenarioVersion->snapshot;
            $settings = array_replace($snapshot['settings'], $changes, ['origin' => $snapshot['settings']['origin'] ?? $original->id]);
            unset($snapshot['settings']);

            return $this->persist($case, $settings, $snapshot, $actor);
        }, 3);
    }

    private function persist(CaseFile $case, array $settings, array $snapshot, int $actor): Run
    {
        $snapshot['settings'] = $settings;
        $fingerprint = hash('sha256', $this->canonical(['version' => FlujoIncremental::VERSION, 'snapshot' => $snapshot]));
        if ($run = $case->runs()->where('fingerprint', $fingerprint)->first()) {
            return $run;
        }
        $runResults = [];
        $options=collect($snapshot['alternatives'])->sortBy('id')->all();
        foreach ($options as $code=>$alternative) {
            $inputs=array_map(fn($field)=>$field['value'],$alternative['fields']);
            $zero=$alternative['zero_baseline'] ?? ($code==='R' && (float)$alternative['reference_budget']===0.);
            $runResults[$code]=$this->engine->execute($inputs,$settings,$zero,$alternative['assets'] ?? [],$alternative['savings'] ?? null);
        }
        $comparison=$this->comparison->execute($runResults,$options,array_values($runResults)[0]['factors'],$settings);
        $scenario = ScenarioVersion::create(['case_id' => $case->id, 'decision_id'=>$settings['decision_id'] ?? null, 'name' => $settings['name'], 'rate' => $settings['rate'], 'years' => $settings['years'],
            'tax_rate' => $settings['tax_rate'], 'perspective' => $settings['perspective'], 'snapshot' => $snapshot,
            'period_id' => $settings['period_id'] ?? null, 'period_revision' => $settings['period_revision'] ?? null]);
        $run = $case->runs()->create(['scenario_version_id' => $scenario->id, 'user_id' => $actor, 'engine_version' => FlujoIncremental::VERSION,
            'fingerprint' => $fingerprint, 'comparison' => $comparison]);
        foreach ($runResults as $code => $result) {
            $rows = $result['rows'];
            unset($result['rows']);
            $run->indicators()->create(['case_id' => $case->id, 'alternative' => $code, 'data' => $result]);
            $run->annualRows()->createMany(array_map(fn ($row) => ['case_id' => $case->id, 'alternative' => $code, 'year' => $row['year'], 'data' => $row], $rows));
        }
        $case->audit($actor, 'corrida.calculada', $run, ['huella' => $fingerprint, 'motor' => FlujoIncremental::VERSION]);

        return $run;
    }

    private function ledgerTrace(?Period $period, array $mapping, \Illuminate\Support\Collection $lines): array
    {
        $net = $lines->reduce(fn ($sum,$line) => bcadd($sum,(string)$line->amount,2),'0.00');
        return [
            'period_id'=>$period?->id,'period_revision'=>$period?->revision,'account_id'=>$mapping['account_id'],
            'account_code'=>$lines->first()?->code,'factor'=>$mapping['factor'],'net'=>$net,
            'value'=>$lines->isNotEmpty() && bccomp($net,'0',2)>=0 ? (float)bcmul($net,$mapping['factor'],8) : null,
            'lines'=>$lines->map(fn ($line)=>(array)$line)->all(),
        ];
    }

    private function record(Input $input): array
    {
        return ['id' => $input->id, 'value' => $input->value === null ? null : (float) $input->value, 'version' => $input->version, 'label' => $input->label,
            'nature' => $input->nature, 'unit' => $input->unit, 'dependency' => $input->dependency, 'date' => $input->effective_on?->toDateString(),
            'supported' => $input->supported(), 'note' => $input->note, 'sources' => $input->evidence->sortBy('id')->map(fn ($evidence) => $this->attachment($evidence))->values()->all()];
    }

    private function attachment($evidence): array
    {
        return ['id' => $evidence->id, 'kind' => $evidence->kind, 'title' => $evidence->title, 'origin' => $evidence->origin,
            'locator' => $evidence->locator, 'date' => $evidence->document_date?->toDateString(), 'sha256' => $evidence->sha256];
    }

    private function canonical(array $value): string
    {
        $sort = function (array $items) use (&$sort): array {
            if (! array_is_list($items)) {
                ksort($items);
            }

            return array_map(fn ($item) => is_array($item) ? $sort($item) : $item,$items);
        };

        return json_encode($sort($value),JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
}
