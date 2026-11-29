<?php

namespace App\Http\Controllers;

use App\Models\CaseFile;
use App\Models\Evidence;
use App\Models\PeriodCost;
use App\Services\Costos\CosteoPeriodo;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class CosteoPeriodoController extends Controller
{
    public function show(CaseFile $case,int $period,CosteoPeriodo $cost)
    {
        $period=$case->periods()->findOrFail($period);
        $record=PeriodCost::where('case_id',$case->id)->with('evidence')->where('period_id',$period->id)->first();
        $result=$record ? $cost->calculate($record->method,$record->inputs) : null;
        $files=$case->evidence()->visibleTo(request()->user(), $case)->orderBy('title')->get();
        return view('contabilidad.period-cost',compact('case','period','record','result','files'));
    }

    public function store(Request $request,CaseFile $case,int $period,CosteoPeriodo $cost)
    {
        Gate::authorize('account',$case);
        $rules=[
            'method'=>'required|in:process,direct','nature'=>'required|in:estimated,documented','origin'=>'required|string|max:180','note'=>'nullable|string|max:1000',
            'evidence_id'=>['required_if:nature,documented','nullable','integer',Evidence::visibleRule($case, request()->user())],
            'material_method'=>'nullable|in:direct,inventory','wip'=>'nullable|in:yes,no','portions'=>'nullable|integer|min:1|max:100000000',
        ];
        foreach (['unit_cost','material','initial_material','purchases','final_material','labor','overhead','initial_wip','final_wip'] as $field) {
            $rules[$field]='nullable|decimal:0,4|min:0|max:999999999';
        }
        $data=$request->validate($rules);
        $inputs=array_diff_key($data,array_flip(['method','nature','origin','note','evidence_id']));
        $result=$cost->calculate($data['method'],$inputs);
        if (($result['materials']!==null && $result['materials']<0) || ($result['total']!==null && $result['total']<0)) {
            throw ValidationException::withMessages(['final_material'=>'La existencia final supera el costo disponible. Revisa inventario y producción en proceso.']);
        }
        DB::transaction(function() use($case,$period,$data,$inputs,$request){
            CaseFile::query()->lockForUpdate()->findOrFail($case->id);
            $period=$case->periods()->lockForUpdate()->findOrFail($period);
            $record=PeriodCost::updateOrCreate(['case_id'=>$case->id,'period_id'=>$period->id],[
                'method'=>$data['method'],'nature'=>$data['nature'],'origin'=>$data['origin'],'note'=>$data['note'] ?? null,
                'evidence_id'=>$data['evidence_id'] ?? null,'inputs'=>$inputs,'user_id'=>$request->user()->id,
            ]);
            $case->audit($request->user()->id,'costeo.periodo',$record,['metodo'=>$data['method']]);
        });
        return redirect()->route('periods.cost',[$case,$period])->with('status','Ficha de costos guardada.');
    }
}

