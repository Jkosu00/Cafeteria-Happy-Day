<?php

namespace App\Services\Inversion;

use App\Models\Alternative;
use App\Models\CaseFile;
use App\Models\InvestmentDecision;

class OpcionesInversion
{
    public function initial(CaseFile $case): InvestmentDecision
    {
        return InvestmentDecision::where('case_id',$case->id)->oldest('id')->first()
            ?? InvestmentDecision::create([
                'case_id'=>$case->id,'title'=>mb_substr($case->decision,0,170),
                'required_service'=>'Atender el volumen habitual con condiciones equivalentes de capacidad, espacio y operación.',
                'criterion'=>'vpn_before',
            ]);
    }

    public function fields(CaseFile $case,Alternative $alternative): void
    {
        foreach (Alternative::criteria() as $criterion=>$label) {
            $alternative->checks()->firstOrCreate(compact('criterion'),['case_id'=>$case->id]);
        }
        foreach (Alternative::fields() as $key=>[$label,$unit,$dependency]) {
            $case->inputs()->firstOrCreate(['key'=>"alt.{$alternative->code}.$key"],compact('label','unit','dependency'));
        }
    }

    public function duplicate(CaseFile $case,Alternative $original,Alternative $copy): void
    {
        $records=$case->inputs()->where('key','like',"alt.{$original->code}.%")->with('evidence')->get();
        foreach ($records as $input) {
            $key=substr($input->key,strrpos($input->key,'.')+1);
            $target=$case->inputs()->where('key',"alt.{$copy->code}.$key")->first();
            if (!$target) continue;
            $target->update($input->only(['value','nature','effective_on','note','ledger_source']));
            $target->evidence()->syncWithPivotValues($input->evidence->modelKeys(),['case_id'=>$case->id,'confirms'=>$target->label]);
        }
        foreach ($original->assets as $asset) {
            $copy->assets()->create($asset->only(['case_id','evidence_id','corroborating_evidence_id','name','classification','cost','residual','life','fiscal_life','policy']));
        }
    }
}

