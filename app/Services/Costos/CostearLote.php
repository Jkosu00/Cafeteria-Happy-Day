<?php

namespace App\Services\Costos;

use App\Models\Batch;

class CostearLote
{
    public function execute(Batch $batch): array
    {
        $totals = array_fill_keys(['mp', 'mod', 'cif', 'cif_real', 'package', 'period'], 0.);
        $priceVariance = $quantityVariance = 0.;
        $standardComplete = $batch->lines->isNotEmpty();
        foreach ($batch->lines as $line) {
            $totals[$line->category] += (float) $line->quantity * (float) $line->unit_cost;
            if (in_array($line->category, ['cif_real', 'period'], true)) {
                continue;
            }
            if ($line->standard_quantity === null || $line->standard_price === null) {
                $standardComplete = false;

                continue;
            }
            $priceVariance += (float) $line->quantity * ((float) $line->unit_cost - (float) $line->standard_price);
            $quantityVariance += ((float) $line->quantity - (float) $line->standard_quantity) * (float) $line->standard_price;
        }
        $events = $batch->events->reject(fn ($event) => $batch->events->contains('correction_of', $event->id));
        $losses = $batch->losses->whereIn('event_id', $events->pluck('id'));
        $lossKg = $losses->sum(fn ($loss) => (float) $loss->kg);
        $storageKg = $losses->where('storage_related', true)->sum(fn ($loss) => (float) $loss->kg);
        $missingLossCost = $losses->contains(fn ($loss) => $loss->avoidable_cost_kg === null);
        $lossCost = $missingLossCost ? null : $losses->sum(fn ($loss) => (float) $loss->kg * (float) $loss->avoidable_cost_kg);
        $storageCost = $losses->where('storage_related', true)->contains(fn ($loss) => $loss->avoidable_cost_kg === null) ? null :
            $losses->where('storage_related', true)->sum(fn ($loss) => (float) $loss->kg * (float) $loss->avoidable_cost_kg);
        $abnormal = $losses->where('abnormal', true);
        $abnormalCost = $abnormal->contains(fn ($loss) => $loss->avoidable_cost_kg === null) ? null :
            $abnormal->sum(fn ($loss) => (float) $loss->kg * (float) $loss->avoidable_cost_kg);
        $coverageByStage = [];
        foreach (Batch::stages() as $stage => $label) {
            $planned = (int) ($batch->planned_controls[$stage] ?? 0);
            $performed = $events->where('stage', $stage)->whereIn('kind', ['reading', 'deviation'])->count();
            $coverageByStage[$stage] = ['planned' => $planned, 'performed' => $performed, 'covered' => min($planned, $performed)];
        }
        $planned = array_sum(array_column($coverageByStage, 'planned'));
        $coverage = $planned ? array_sum(array_column($coverageByStage, 'covered')) / $planned : null;
        $lossRate = (float) $batch->processed_kg > 0 && $events->isNotEmpty() ? $lossKg / (float) $batch->processed_kg : null;
        $conversion = $totals['mod'] + $totals['cif'];
        $baseProduction = $totals['mp'] + $conversion;
        $wip = $unit = $portionsTotal = $withoutPackage = $withPackage = null;
        $packageUnits = $batch->lines->where('category', 'package')->sum(fn ($line) => (float) $line->quantity);
        $costReady = $batch->lines->whereIn('category', ['mp', 'mod', 'cif'])->isNotEmpty()
            && $abnormalCost !== null && $abnormalCost <= $baseProduction && $batch->portions > 0 && $packageUnits <= $batch->portions;
        if ($costReady) {
            $allocatable = $baseProduction - $abnormalCost;
            $materialShare = $baseProduction > 0 ? $totals['mp'] / $baseProduction : 0;
            $wm = $batch->wip_units * (float) $batch->wip_material;
            $wc = $batch->wip_units * (float) $batch->wip_conversion;
            $wip = $allocatable * $materialShare * $wm / ($batch->portions + $wm)
                + $allocatable * (1 - $materialShare) * $wc / ($batch->portions + $wc);
            $withoutPackage = ($allocatable - $wip) / $batch->portions;
            $withPackage = $packageUnits ? $withoutPackage + $totals['package'] / $packageUnits : null;
            $roundedChannelTotal = round($withoutPackage, 2) * ($batch->portions - $packageUnits) + round($withPackage ?? 0, 2) * $packageUnits;
            $portionsTotal = $allocatable - $wip + $totals['package'];
            $unit = $portionsTotal / $batch->portions;
        }
        $cifVariance = $batch->lines->contains('category', 'cif_real') ? $totals['cif_real'] - $totals['cif'] : null;

        return compact('totals', 'priceVariance', 'quantityVariance', 'standardComplete', 'lossKg', 'storageKg', 'lossCost', 'storageCost',
            'abnormalCost', 'coverageByStage', 'coverage', 'lossRate', 'wip', 'unit', 'portionsTotal', 'withoutPackage', 'withPackage',
            'packageUnits', 'events', 'cifVariance') + ['roundedChannelTotal' => $roundedChannelTotal ?? null];
    }
}
