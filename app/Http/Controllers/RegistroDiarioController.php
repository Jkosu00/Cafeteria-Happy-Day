<?php

namespace App\Http\Controllers;

use App\Models\CaseFile;
use App\Models\DailyOperation;
use App\Models\Evidence;
use App\Services\Contabilidad\PublicarAsiento;
use App\Services\Contabilidad\RegistroDiario;
use App\Services\GuardarEvidencia;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class RegistroDiarioController extends Controller
{
    public function form(Request $request,CaseFile $case,RegistroDiario $daily)
    {
        Gate::authorize('operate',$case);
        $kind=$request->validate(['tipo'=>['nullable',Rule::in(array_keys(DailyOperation::labels()))]])['tipo'] ?? 'sale';
        $copy=$request->integer('copia') ? DailyOperation::where('case_id',$case->id)->with('movement')->findOrFail($request->integer('copia')) : null;
        if ($copy) $kind=$copy->kind;
        $collection=in_array($kind,['pay','collect'],true);
        $documents=$collection ? $daily->openDocuments($case)->whereIn('kind',$kind==='pay' ? ['purchase','expense'] : ['sale'])
            ->orderBy('due_on')->get()->filter(fn($item)=>$item->posted() && bccomp($item->balance(),'0',2)>0) : collect();
        $selected=$documents->firstWhere('id',$request->integer('documento') ?: $copy?->original_id);
        $files=$case->evidence()->visibleTo(request()->user(), $case)->latest()->limit(150)->get();
        $key=(string)Str::uuid();
        $open=$case->periods()->where('status','open')->exists();

        return view('contabilidad.daily',compact('case','kind','collection','documents','selected','files','key','copy','open'));
    }

    public function store(Request $request,CaseFile $case,RegistroDiario $daily,GuardarEvidencia $evidence)
    {
        Gate::authorize('operate',$case);
        $data=$request->validate([
            'kind'=>['required',Rule::in(array_keys(DailyOperation::labels()))],
            'date'=>'required|date_format:Y-m-d','description'=>'required|string|max:500',
            'amount'=>'required|decimal:0,2|gt:0|max:999999999999',
            'party'=>'required_unless:kind,pay,collect|nullable|string|max:160',
            'payment_mode'=>'required|in:cash,bank,credit',
            'due_on'=>'required_if:payment_mode,credit|nullable|date_format:Y-m-d|after_or_equal:date',
            'original_id'=>['required_if:kind,pay,collect','nullable','integer',Rule::exists('daily_operations','id')->where('case_id',$case->id)],
            'submission_key'=>'required|uuid','file'=>'nullable|file|mimes:pdf,jpg,jpeg,png,txt,csv,xlsx|max:10240',
            'evidence_id'=>['nullable','integer',Evidence::visibleRule($case, request()->user())],
        ]);
        abort_if(in_array($data['kind'],['pay','collect','loan'],true) && $data['payment_mode']==='credit',422,'Elige efectivo o banco para esta operación.');
        if ($prior=$daily->existing($case,$data['submission_key'])) return redirect()->route('entries.show',[$case,$prior]);
        $actor=$request->user()->id;
        $entry=$request->hasFile('file')
            ? $evidence->execute($case,$request->file('file'),[
                'title'=>$data['description'],'kind'=>in_array($data['kind'],['purchase','expense'],true) ? 'invoice' : 'book',
                'origin'=>$data['party'] ?? 'Comprobante de liquidación','locator'=>'Documento completo','document_date'=>$data['date'],'restricted'=>true,
            ],$actor,fn(Evidence $file)=>$daily->create($case,$data,$actor,$file->id))
            : $daily->create($case,$data,$actor,isset($data['evidence_id']) ? (int)$data['evidence_id'] : null);

        return redirect()->route('entries.show',[$case,$entry])->with('status','Registro preparado. Revisa la propuesta y confirma.');
    }

    public function publish(Request $request,CaseFile $case,int $entry,PublicarAsiento $publisher)
    {
        Gate::authorize('operate',$case);
        $case->entries()->whereHas('movement.dailyOperation')->findOrFail($entry);
        $version=$request->validate(['version'=>'required|integer|min:1'])['version'];
        $published=$publisher->execute($case,$entry,(int)$version,$request->user()->id);
        return redirect()->route('entries.show',[$case,$published])->with('status','Operación registrada y reflejada en el mayor.');
    }

    public function balances(Request $request,CaseFile $case,RegistroDiario $daily)
    {
        $filters=$request->validate(['q'=>'nullable|string|max:150','estado'=>'nullable|in:open,paid,late,all','tipo'=>'nullable|in:pay,collect']);
        $query=$daily->openDocuments($case)->whereHas('movement.entries',fn($entries)=>$entries->where('status','published')->whereNull('reverses_id'))
            ->when($filters['q'] ?? null,fn($q,$term)=>$q->where('party','ilike','%'.$term.'%'))
            ->when($filters['tipo'] ?? null,fn($q,$kind)=>$q->whereIn('kind',$kind==='pay' ? ['purchase','expense'] : ['sale']));
        $rows=$query->orderBy('due_on')->get()->filter(function($row) use($filters){
            if (!$row->posted()) return false;
            $balance=bccomp($row->balance(),'0',2)>0;
            return match($filters['estado'] ?? 'open') {
                'paid'=>!$balance, 'open'=>$balance, 'late'=>$balance && $row->due_on?->lt(today()), default=>true,
            };
        })->values();
        $page=\Illuminate\Pagination\LengthAwarePaginator::resolveCurrentPage();
        $items=new \Illuminate\Pagination\LengthAwarePaginator($rows->forPage($page,25),$rows->count(),25,$page,
            ['path'=>$request->url(),'query'=>$request->query()]);
        return view('contabilidad.balances',compact('case','items'));
    }

    public function exclude(Request $request,CaseFile $case,int $movement)
    {
        Gate::authorize('account',$case);
        $reason=$request->validate(['reason'=>'required|string|min:8|max:500'])['reason'];
        $period=DB::transaction(function () use($request,$case,$movement,$reason){
            CaseFile::query()->lockForUpdate()->findOrFail($case->id);
            $record=$case->movements()->unresolved()->findOrFail($movement);
            $period=$case->periods()->lockForUpdate()->findOrFail($record->period_id);
            abort_unless(in_array($period->status,['open','review'],true),409,'Este periodo ya está cerrado.');
            $record->update(['excluded_at'=>now(),'excluded_by'=>$request->user()->id,'exclusion_reason'=>$reason]);
            $case->audit($request->user()->id,'movimiento.excluido',$record,['motivo'=>$reason]);
            return $period;
        });
        return redirect()->route('periods.show',[$case,$period])->with('status','Exclusión documentada.');
    }
}

