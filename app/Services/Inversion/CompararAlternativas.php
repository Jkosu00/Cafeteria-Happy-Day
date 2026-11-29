<?php

namespace App\Services\Inversion;

use App\Models\Alternative;
use App\Models\InvestmentDecision;

class CompararAlternativas
{
    public function execute(array $results,array $alternatives,array $factors,array $settings=[]): array
    {
        $criterion=$settings['criterion'] ?? 'vpn_before';
        $reference=$settings['reference_code'] ?? (isset($alternatives['R']) ? 'R' : array_key_first($alternatives));
        $labels=InvestmentDecision::criteria();
        $ready=$eligible=$pending=[];
        foreach ($alternatives as $code=>$alternative) {
            $metric=$this->metric($results[$code],$criterion);
            if ($metric!==null) $ready[$code]=$metric;
            $states=array_column($alternative['checks'],'state');
            if (in_array('fail',$states,true)) continue;
            if ($metric===null || !$states || in_array('pending',$states,true) || count($states)<count(Alternative::criteria())) {
                $pending[]=$code;
                continue;
            }
            $eligible[$code]=$metric;
        }
        if ($criterion==='cost') {
            asort($ready,SORT_NUMERIC);
            asort($eligible,SORT_NUMERIC);
        } else {
            arsort($ready,SORT_NUMERIC);
            arsort($eligible,SORT_NUMERIC);
        }
        $best=$eligible ? reset($eligible) : null;
        $ties=$eligible ? array_keys(array_filter($eligible,fn($value)=>round($value,2)===round($best,2))) : [];
        $winner=empty($pending) && count($ties)===1 ? $ties[0] : null;
        $state=match(true) {
            $pending!==[]=>'Decisión pendiente',
            !$eligible=>'Revisar alternativas',
            count($ties)>1=>'Empate al centavo',
            default=>$labels[$criterion],
        };

        $others=array_values(array_diff(array_keys($alternatives),[$reference]));
        $pairs=[];
        foreach ($others as $i=>$target) {
            foreach (array_slice($others,0,$i) as $base) $pairs[]=[$target,$base];
        }
        if (isset($alternatives[$reference])) foreach ($others as $target) $pairs[]=[$target,$reference];

        $deltas=[];
        $engine=new FlujoIncremental(new Indicadores,new Depreciacion);
        foreach ($pairs as [$target,$base]) {
            $current=$results[$target]['breakdown'];
            $previous=$results[$base]['breakdown'];
            $estimateCurrent=$current['initial'] ?? $current['investment'] ?? $alternatives[$target]['reference_budget'] ?? null;
            $estimatePrevious=$previous['initial'] ?? $previous['investment'] ?? $alternatives[$base]['reference_budget'] ?? null;
            $initial=$estimateCurrent!==null && $estimatePrevious!==null ? $estimateCurrent-$estimatePrevious : null;
            $metric=$this->metric($results[$target],$criterion);
            $referenceMetric=$this->metric($results[$base],$criterion);
            $difference=$metric!==null && $referenceMetric!==null ? $metric-$referenceMetric : null;
            $threshold=$monthly=null;
            $inputsReady=$current['initial']!==null && $previous['initial']!==null && $current['annual_cost']!==null
                && $previous['annual_cost']!==null && $current['salvage']!==null && $previous['salvage']!==null;
            if ($criterion!=='cost' && $referenceMetric!==null && !empty($results[$target]['profile'])) {
                $monthly=$engine->breakEven($results[$target]['profile'],$referenceMetric,$criterion==='vpn_after');
                $baseBenefit=$results[$base]['breakdown']['benefit'] ?? null;
                $threshold=$monthly!==null && $baseBenefit!==null ? 12*$monthly-$baseBenefit : null;
            } elseif ($inputsReady && $criterion==='vpn_before' && !array_key_exists('profile',$results[$target])) {
                $threshold=($initial-($current['salvage']-$previous['salvage'])*$factors['pf'])*$factors['ap']+($current['annual_cost']-$previous['annual_cost']);
            }
            $incremental = [];
            foreach (['before'=>'net','after'=>'after_net'] as $basis=>$column) {
                $incremental[$basis] = $this->incremental($results[$target],$results[$base],$column,(float)($settings['rate'] ?? 0));
            }
            $deltas[]=compact('incremental','target','base','initial','difference','threshold','monthly','inputsReady');
        }
        $criterionLabel=$labels[$criterion];
        $partialWinner=array_key_first($ready);
        return compact('ready','eligible','pending','winner','state','ties','deltas','criterion','criterionLabel','reference','partialWinner');
    }

    private function incremental(array $target, array $base, string $column, float $rate): ?array
    {
        $targetRows = $target['rows'] ?? [];
        $baseRows = $base['rows'] ?? [];
        if (!$targetRows || array_column($targetRows,'year') !== array_column($baseRows,'year')
            || !isset($targetRows[0][$column],$baseRows[0][$column])) return null;

        // Orient the differential from the lower to the higher actual initial outlay.
        $direction = $targetRows[0][$column] > $baseRows[0][$column] ? -1 : 1;
        $flows = [];
        $vpn = 0.;
        foreach ($targetRows as $index=>$row) {
            if (!isset($row[$column],$baseRows[$index][$column])) return null;
            $difference = $direction*($row[$column]-$baseRows[$index][$column]);
            $flows[$row['year']] = $difference;
            $vpn += $difference*$row['factor'];
        }
        $irr = (new Indicadores)->irr($flows);
        return ['direction'=>$direction,'flows'=>$flows,'vpn'=>$vpn,'tir'=>$irr['rate'] === null ? null : 100*$irr['rate'],
            'status'=>$irr['status'],'tmar'=>100*$rate];
    }

    private function metric(array $data,string $criterion): ?float
    {
        return match($criterion) {
            'cost'=>$data['cost']['caue'] ?? $data['before']['caue'] ?? null,
            'vpn_after'=>$data['after']['vpn'] ?? null,
            default=>$data['before']['vpn'] ?? null,
        };
    }

    public function life(float $investment,float $rate,array $cost,float|array $resale): array
    {
        $resales=array_values((array)$resale);
        if ($rate<=-1 || $investment<0 || count($cost)!==count($resales) || !$cost) {
            throw new \InvalidArgumentException('Completa el costo y rescate para cada edad.');
        }
        $math=new Indicadores;
        $result=[];
        $running=$investment;
        foreach (array_values($cost) as $i=>$costYear) {
            $year=$i+1;
            $factors=$math->factors($rate,$year);
            $running+=$costYear*$factors['pf'];
            $result[$year]=($running-$resales[$i]*$factors['pf'])*$factors['ap'];
        }
        return ['years'=>$result,'best'=>array_search(min($result),$result,true)];
    }
}

