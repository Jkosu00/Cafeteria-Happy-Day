<?php

namespace App\Http\Controllers;

use App\Models\CaseFile;
use App\Models\Evidence;
use App\Models\InvestmentDecision;
use App\Services\Inversion\OpcionesInversion;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class DecisionController extends Controller
{
    public function store(Request $request,CaseFile $case)
    {
        Gate::authorize('evaluate',$case);
        $data=$request->validate($this->rules());
        $decision=DB::transaction(function() use($request,$case,$data){
            CaseFile::query()->lockForUpdate()->findOrFail($case->id);
            $decision=InvestmentDecision::create($data+['case_id'=>$case->id]);
            $case->audit($request->user()->id,'decision.registrada',$decision);
            return $decision;
        });
        return redirect()->route('investment.index',[$case,'decision'=>$decision->id])->with('status','Decisión creada. Agrega las opciones que prestarán el servicio.');
    }

    public function update(Request $request,CaseFile $case,int $decision)
    {
        Gate::authorize('evaluate',$case);
        $data=$request->validate($this->rules()+['reference_code'=>'nullable|string|max:12']);
        DB::transaction(function() use($request,$case,$decision,$data){
            CaseFile::query()->lockForUpdate()->findOrFail($case->id);
            $record=$case->decisions()->lockForUpdate()->findOrFail($decision);
            if (!empty($data['reference_code']) && !$record->alternatives()->whereNull('archived_at')->where('code',$data['reference_code'])->exists()) {
                throw ValidationException::withMessages(['reference_code'=>'Elige una opción activa de esta decisión.']);
            }
            $record->update($data);
            $case->audit($request->user()->id,'decision.actualizada',$record);
        });
        return redirect()->route('investment.index',[$case,'decision'=>$decision])->with('status','Servicio, criterio y referencia actualizados.');
    }

    public function option(Request $request,CaseFile $case,int $decision,OpcionesInversion $options)
    {
        Gate::authorize('evaluate',$case);
        $data=$request->validate([
            'name'=>'required|string|max:120','package'=>'required|string|max:2000','copy_from'=>'nullable|integer',
            'zero_baseline'=>'nullable|boolean',
        ]);
        $record=DB::transaction(function() use($request,$case,$decision,$options,$data){
            CaseFile::query()->lockForUpdate()->findOrFail($case->id);
            $decision=$case->decisions()->lockForUpdate()->findOrFail($decision);
            $source=isset($data['copy_from']) ? $decision->alternatives()->with('assets')->findOrFail($data['copy_from']) : null;
            $option=$decision->alternatives()->create([
                'case_id'=>$case->id,'code'=>'O'.Str::upper(Str::random(9)),'name'=>$data['name'],'package'=>$data['package'],
                'zero_baseline'=>array_key_exists('zero_baseline',$data) ? (bool)$data['zero_baseline'] : ($source?->zero_baseline ?? false),
                'savings'=>$source?->savings,'reference_budget'=>$source?->reference_budget,
            ]);
            $options->fields($case,$option);
            if ($source) $options->duplicate($case,$source,$option);
            if (!$decision->reference_code) $decision->update(['reference_code'=>$option->code]);
            $case->audit($request->user()->id,$source ? 'alternativa.duplicada' : 'alternativa.creada',$option);
            return $option;
        });
        return redirect()->route('investment.index',[$case,'decision'=>$decision])->with('status','Opción guardada.');
    }

    public function archive(Request $request,CaseFile $case,int $alternative)
    {
        Gate::authorize('evaluate',$case);
        $option=DB::transaction(function() use($request,$case,$alternative){
            CaseFile::query()->lockForUpdate()->findOrFail($case->id);
            $option=$case->alternatives()->with('decision')->lockForUpdate()->findOrFail($alternative);
            if (!$option->archived_at && $option->decision?->reference_code===$option->code) {
                throw ValidationException::withMessages(['reference_code'=>'Elige otra referencia antes de archivar esta opción.']);
            }
            $option->update(['archived_at'=>$option->archived_at ? null : now(),'version'=>$option->version+1]);
            $case->audit($request->user()->id,$option->archived_at ? 'alternativa.archivada' : 'alternativa.restaurada',$option);
            return $option;
        });
        return redirect()->route('investment.index',[$case,'decision'=>$option->decision_id])->with('status',$option->archived_at ? 'Opción archivada.' : 'Opción restaurada.');
    }

    public function savings(Request $request,CaseFile $case,int $alternative)
    {
        Gate::authorize('evaluate',$case);
        $data=$request->validate([
            'version'=>'required|integer|min:1','method'=>'required|in:monthly,quantity,unknown',
            'monthly'=>'nullable|required_if:method,monthly|decimal:0,4|between:-999999999,999999999',
            'avoided_kg'=>'nullable|required_if:method,quantity|decimal:0,4|between:-999999999,999999999',
            'avoidable_price'=>'nullable|required_if:method,quantity|decimal:0,4|min:0|max:999999999',
            'period'=>'nullable|required_unless:method,unknown|date_format:Y-m','origin'=>'nullable|required_unless:method,unknown|string|max:180',
            'nature'=>'nullable|required_unless:method,unknown|in:estimated,documented',
            'evidence_id'=>['nullable','required_if:nature,documented','integer',Evidence::visibleRule($case, request()->user())],
            'corroborating_evidence_id'=>['nullable','integer','different:evidence_id',Evidence::visibleRule($case, request()->user())],
        ]);
        $allowed=match($data['method']){
            'monthly'=>['method','monthly','period','origin','nature','evidence_id','corroborating_evidence_id'],
            'quantity'=>['method','avoided_kg','avoidable_price','period','origin','nature','evidence_id','corroborating_evidence_id'],
            default=>['method'],
        };
        $profile=array_intersect_key($data,array_flip($allowed));
        $profile['formula']=match($profile['method']){
            'monthly'=>'USD/mes × 12',
            'quantity'=>'kg evitados/mes × USD/kg × 12',
            default=>null,
        };
        $option=DB::transaction(function() use($request,$case,$alternative,$data,$profile){
            CaseFile::query()->lockForUpdate()->findOrFail($case->id);
            $option=$case->alternatives()->whereNull('archived_at')->lockForUpdate()->findOrFail($alternative);
            abort_unless($option->version===(int)$data['version'],409,'La opción cambió. Recarga antes de guardar.');
            $option->update(['savings'=>$profile,'version'=>$option->version+1,'zero_baseline'=>false]);
            $case->audit($request->user()->id,'alternativa.ahorro',$option,['metodo'=>$profile['method']]);
            return $option;
        });
        return redirect()->route('investment.index',[$case,'decision'=>$option->decision_id])->with('status','Método de ahorro guardado.');
    }

    private function rules(): array
    {
        return ['title'=>'required|string|max:170','required_service'=>'required|string|max:2000',
            'criterion'=>['required',Rule::in(array_keys(InvestmentDecision::criteria()))]];
    }
}

