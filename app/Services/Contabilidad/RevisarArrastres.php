<?php

namespace App\Services\Contabilidad;

use App\Models\CaseFile;
use App\Models\Entry;
use App\Models\Period;
use App\Models\PeriodImpact;
use Illuminate\Support\Collection;

class RevisarArrastres
{
    public function afterPosting(CaseFile $case,Period $origin,Entry $entry,Collection $lines,int $actor): void
    {
        $affectsBalance=$lines->groupBy('account_id')->contains(function ($group) {
            if (!in_array($group->first()->account->group,['asset','liability','equity'],true)) return false;
            $net=$group->reduce(fn($total,$line)=>bcadd($total,bcsub($line->debit,$line->credit,2),2),'0.00');
            return bccomp($net,'0',2)!==0;
        });
        if (!$affectsBalance) return;
        $periods=$case->periods()->whereDate('starts_on','>',$origin->ends_on)
            ->where('status','closed')->orderBy('starts_on')->lockForUpdate()->get();
        foreach ($periods as $period) {
            $impact=PeriodImpact::firstOrCreate(['period_id'=>$period->id,'entry_id'=>$entry->id],[
                'case_id'=>$case->id,'previous_revision'=>$period->revision,
            ]);
            if (!$impact->wasRecentlyCreated) continue;
            $period->update(['review_required'=>true]);
            $case->audit($actor,'periodo.arrastre_afectado',$period,['asiento'=>$entry->id,'origen'=>$origin->id]);
        }
    }
}

