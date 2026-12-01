<?php

namespace App\Services\Inversion;

use App\Models\Alternative;

class FlujoIncremental
{
    public const VERSION='2.1.1';

    public const COST_FIELDS=['investment','energy_use','days','tariff','maintenance','supplies','work','opportunity','resale','retirement','working_capital','recovery'];

    public function __construct(private Indicadores $math,private Depreciacion $depreciation) {}

    public function execute(array $input,array $settings,bool $reference=false,array $assets=[],?array $savings=null): array
    {
        $rate=(float)$settings['rate'];
        $years=(int)$settings['years'];
        $taxRate=$settings['tax_rate'];
        $perspective=$settings['perspective'];
        $factors=$this->math->factors($rate,$years);
        $v=$input;
        $measurement=null;
        if ($reference) {
            $v=array_fill_keys([...self::COST_FIELDS,'benefit','asset_cost','book_residual','life','fiscal_life','exit_tax_rule'],0);
            $v['life']=$v['fiscal_life']=$years;
        } elseif ($savings) {
            $v['benefit']=match($savings['method']) {
                'monthly'=>isset($savings['monthly']) ? 12*(float)$savings['monthly'] : null,
                'quantity'=>isset($savings['avoided_kg'],$savings['avoidable_price']) ? 12*(float)$savings['avoided_kg']*(float)$savings['avoidable_price'] : null,
                default=>null,
            };
        } elseif (($v['benefit'] ?? null)===null) {
            $measurement=$this->benefitFromMeasurement($v);
            if ($measurement) $v['benefit']=$measurement['benefit'];
        }
        if (!isset($v['investment']) && isset($v['purchase_price'],$v['installation'],$v['initial_other'])) {
            $v['investment']=$v['purchase_price']+$v['installation']+$v['initial_other'];
        }
        if (!$reference) {
            foreach (['benefit'=>'benefit_change','tariff'=>'tariff_change','investment'=>'investment_change'] as $field=>$change) {
                if (isset($v[$field])) $v[$field]*=1+($settings[$change] ?? 0);
            }
        }

        $fields=Alternative::fields();
        $missing=array_values(array_map(fn($key)=>['field'=>$key,'label'=>$fields[$key][0],'dependency'=>$fields[$key][2]],
            array_filter([...self::COST_FIELDS,'benefit'],fn($key)=>!isset($v[$key]))));
        $electricity=isset($v['energy_use'],$v['days'],$v['tariff']) ? round($v['energy_use']*$v['days']*$v['tariff'],6) : null;
        $cashOpex=isset($electricity,$v['maintenance'],$v['supplies'],$v['work']) ? $electricity+$v['maintenance']+$v['supplies']+$v['work'] : null;
        $economicOpex=isset($cashOpex,$v['opportunity']) ? $cashOpex+$v['opportunity'] : null;
        $costs=$perspective==='cash' ? $cashOpex : $economicOpex;
        $salvage=isset($v['resale'],$v['retirement']) ? $v['resale']-$v['retirement'] : null;
        $initial=isset($v['investment'],$v['working_capital']) ? $v['investment']+$v['working_capital'] : null;
        $annualPortion=($v['annual_portions'] ?? 0)>0 && isset($v['annual_base_cost'],$v['benefit'],$costs)
            ? ($v['annual_base_cost']+$costs-$v['benefit'])/$v['annual_portions'] : null;
        $breakdown=['initial'=>$initial,'investment'=>$v['investment'] ?? null,'benefit'=>$v['benefit'] ?? null,
            'electricity'=>$electricity,'annual_cost'=>$costs,'maintenance'=>$v['maintenance'] ?? null,'supplies'=>$v['supplies'] ?? null,
            'work'=>$v['work'] ?? null,'opportunity'=>$v['opportunity'] ?? null,
            'cash_cost'=>$cashOpex,'economic_cost'=>$economicOpex,'salvage'=>$salvage,'portion_cost'=>$annualPortion,'measurement'=>$measurement];

        $straight=$digits=$fiscal=null;
        if (isset($v['asset_cost'],$v['book_residual'],$v['life'])) {
            $straight=$this->depreciation->table((float)$v['asset_cost'],(float)$v['book_residual'],(int)$v['life'],$years,'straight');
            $digits=$this->depreciation->table((float)$v['asset_cost'],(float)$v['book_residual'],(int)$v['life'],$years,'digits');
        }
        if ($taxRate!==null && isset($v['asset_cost'],$v['book_residual'],$v['fiscal_life'])) {
            $fiscal=$this->depreciation->table((float)$v['asset_cost'],(float)$v['book_residual'],(int)$v['fiscal_life'],$years,'straight');
        }
        $assetSchedules=[];
        if ($assets && !$reference) {
            $assetSchedules['straight']=$this->depreciation->assets($assets,$years,'straight');
            $assetSchedules['digits']=$this->depreciation->assets($assets,$years,'digits');
            $straight=$assetSchedules['straight']['total'] ?? null;
            $digits=$assetSchedules['digits']['total'] ?? null;
            $fiscal=$taxRate!==null ? ($this->depreciation->assets($assets,$years,'straight',true)['total'] ?? null) : null;
        }

        $terminal=$this->retirement($v,$salvage,$taxRate,$settings['demo_tax_convention'] ?? false);
        $fiscalReady=$fiscal!==null && $terminal['tax']!==null;
        $costInputs=array_filter($missing,fn($item)=>$item['field']!=='benefit' && !($perspective==='cash' && $item['field']==='opportunity'));
        $cost=$before=$after=$profile=null;
        $rows=[];
        if (!$costInputs) {
            $profile=[];
            $deductible=($settings['demo_tax_convention'] ?? false) ? $costs : $cashOpex;
            for ($t=0;$t<=$years;$t++) {
                $openingCost=$t===0 ? $initial : 0.;
                $operatingCost=$t===0 ? 0. : $costs;
                $rescue=$t===$years ? max(0.,$salvage)+$v['recovery'] : 0.;
                $retirementCost=$t===$years ? max(0.,-$salvage) : 0.;
                $profile[]=[
                    'year'=>$t,'factor'=>exp(-log1p($rate)*$t),'salvage'=>$rescue,
                    'investment'=>$openingCost,'operating_cost'=>$operatingCost,'cost_before_benefit'=>$openingCost+$operatingCost+$retirementCost,
                    'straight'=>$straight[$t] ?? null,'digits'=>$digits[$t] ?? null,
                    'tax_deduction'=>$fiscal[$t]['depreciation'] ?? null,'taxable_cost'=>$t===0 ? 0. : $deductible+($fiscal[$t]['depreciation'] ?? 0.),
                    'tax_rate'=>$fiscalReady ? (float)$taxRate : null,'terminal_tax'=>$t===$years ? ($terminal['tax'] ?? 0.) : 0.,
                ];
            }
            $zero=$this->cashRows($profile,0.);
            $cost=$this->math->calculate($zero,$rate,$years);
            $cost['monthly_threshold']=$this->breakEven($profile,0.,false);
            $cost['monthly_threshold_after']=$fiscalReady ? $this->breakEven($profile,0.,true) : null;
            if (isset($v['benefit'])) {
                $rows=$this->cashRows($profile,(float)$v['benefit']);
                $before=$this->math->calculate($rows,$rate,$years);
                $before['monthly_threshold']=$cost['monthly_threshold'];
                if ($fiscalReady) {
                    $afterRows=array_map(fn($r)=>array_replace($r,['cost'=>$r['cost']+$r['tax'],'net'=>$r['after_net']]),$rows);
                    $after=$this->math->calculate($afterRows,$rate,$years);
                    $after['monthly_threshold']=$this->breakEven($profile,0.,true);
                }
            }
        }
        return compact('missing','factors','breakdown','rows','cost','before','after','straight','digits','assetSchedules','profile','terminal');
    }

    public function breakEven(?array $profile,float $targetVpn,bool $after): ?float
    {
        if (!$profile || ($after && $profile[0]['tax_rate']===null)) return null;
        $score=function (float $annualBenefit) use($profile,$after): float {
            return array_sum(array_column($this->cashRows($profile,$annualBenefit),$after ? 'after_present' : 'present'));
        };
        if (!$after) {
            $annuity=array_sum(array_column(array_slice($profile,1),'factor'));
            return ($targetVpn-$score(0.))/$annuity/12;
        }
        $low=-100.; $high=100.;
        while ($score($low)>$targetVpn && $low>-1e14) $low*=10;
        while ($score($high)<$targetVpn && $high<1e14) $high*=10;
        if ($score($low)>$targetVpn || $score($high)<$targetVpn) return null;
        for ($i=0;$i<90;$i++) {
            $mid=($low+$high)/2;
            if ($score($mid)<$targetVpn) $low=$mid; else $high=$mid;
        }
        return ($low+$high)/24;
    }

    private function cashRows(array $profile,float $annualBenefit): array
    {
        return array_map(function($r) use($annualBenefit){
            $benefit=$r['year'] ? $annualBenefit : 0.;
            $benefits=max(0.,$benefit)+$r['salvage'];
            $cost=$r['cost_before_benefit']+max(0.,-$benefit);
            $net=$benefits-$cost;
            $taxable=$r['tax_rate']===null ? null : max(0.,$benefit-$r['taxable_cost']);
            $tax=$taxable===null ? null : $taxable*$r['tax_rate']+$r['terminal_tax'];
            $after=$tax===null ? null : $net-$tax;
            return $r+['benefits'=>$benefits,'cost'=>$cost,'net'=>$net,'present'=>$net*$r['factor'],'operating_benefit'=>$benefit,
                'taxable'=>$taxable,'tax'=>$tax,'after_net'=>$after,'after_present'=>$after===null ? null : $after*$r['factor']];
        },$profile);
    }

    private function retirement(array $values,?float $net,?float $rate,bool $academic): array
    {
        $rule=$values['exit_tax_rule'] ?? null;
        $book=isset($values['fiscal_book_exit']) ? (float)$values['fiscal_book_exit'] : null;
        $tax=null;
        if ($rate!==null && $net!==null) {
            if ($rule!==null && (float)$rule===1. && $book!==null) $tax=max(0.,$net-$book)*$rate;
            elseif (($rule!==null && (float)$rule===0.) || ($academic && $rule===null) || ($rule===null && $net===0.)) $tax=0.;
        }
        return ['net'=>$net,'book'=>$book,'tax'=>$tax,'academic'=>$academic && $rule===null];
    }

    private function benefitFromMeasurement(array $values): ?array
    {
        $keys=['baseline_kg','baseline_loss','pilot_kg','pilot_loss','annual_kg','avoidable_kg_cost'];
        if (array_filter($keys,fn($key)=>!isset($values[$key]))) return null;
        if ($values['baseline_kg']<=0 || $values['pilot_kg']<=0 || $values['baseline_loss']>$values['baseline_kg'] || $values['pilot_loss']>$values['pilot_kg']) return null;
        $baseline=$values['baseline_loss']/$values['baseline_kg'];
        $pilot=$values['pilot_loss']/$values['pilot_kg'];
        return ['baseline'=>$baseline,'pilot'=>$pilot,'benefit'=>($baseline-$pilot)*$values['annual_kg']*$values['avoidable_kg_cost']];
    }
}

