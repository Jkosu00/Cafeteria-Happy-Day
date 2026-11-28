<?php

namespace App\Http\Controllers;

use App\Models\CaseFile;
use App\Services\Operacion\Dinero;
use App\Services\Contabilidad\RegistroDiario;
use App\Services\Operacion\MayorOperativo;
use App\Services\Operacion\ResumenHistorico;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

class OperacionController extends Controller
{
    public const FACTS=[
        'roles'=>'Personas que venden, cuentan y aprueban', 'granularity'=>'Tickets y resúmenes históricos',
        'devices'=>'Equipo, conectividad e impresora', 'payments'=>'Medios de pago y abonos',
        'presentations'=>'Presentaciones y porciones reales', 'places'=>'Ubicaciones y conteos',
        'bakery'=>'Acuerdo de repostería y consignación', 'tax'=>'Respaldo fiscal externo y política contable',
    ];

    public function overview(Request $request,CaseFile $case, \App\Services\Operacion\Caja $cash, RegistroDiario $daily)
    {
        Gate::authorize('posInspect',$case);
        $date=$request->validate(['on'=>'nullable|date_format:Y-m-d'])['on'] ?? today()->toDateString();
        $sales=DB::table('pos_sales')->where('case_id',$case->id)->where('business_on',$date);
        $periodOpen=$case->periods()->where('status','open')->whereDate('starts_on','<=',$date)->whereDate('ends_on','>=',$date)->exists();
        $gross=(int)(clone $sales)->sum('total');
        $returns=(int)DB::table('pos_returns')->where('case_id',$case->id)->whereDate('created_at',$date)->sum('amount');
        $tenders=DB::table('pos_tenders as t')->join('pos_sales as s','s.id','=','t.sale_id')
            ->where('s.case_id',$case->id)->whereDate('t.created_at',$date)->selectRaw('method,sum(applied) as amount')->groupBy('method')->pluck('amount','method');
        $shifts=DB::table('pos_shifts as s')->join('pos_registers as r','r.id','=','s.register_id')->join('users as u','u.id','=','s.user_id')
            ->where('s.case_id',$case->id)->where('business_on',$date)->select('s.*','r.name as drawer','u.name as cashier')->latest('s.id')->get();
        $pending=DB::table('academic_documents')->where('case_id',$case->id)->whereIn('status',['pending','deferred','rejected'])->count();
        $items=DB::table('pos_sale_lines as l')->joinSub((clone $sales)->select('id'),'s','s.id','=','l.sale_id')
            ->join('stock_items as i','i.id','=','l.item_id')->selectRaw("i.name,SUM(l.quantity) as sold,SUM(l.total - l.tax) as revenue,SUM(l.cost) as cost,
                SUM(CASE WHEN COALESCE(l.snapshot->>'cost_state',CASE WHEN l.snapshot->>'policy' IN ('tracked','none') THEN 'covered' ELSE 'partial' END)='covered' THEN 1 ELSE 0 END) AS covered,COUNT(*) AS lines")
            ->groupBy('i.id','i.name')->get();
        $waste=DB::table('stock_moves as m')->join('stock_items as i','i.id','=','m.item_id')->where('m.case_id',$case->id)
            ->where('m.occurred_on',$date)->whereIn('m.kind',['waste','count_loss'])
            ->selectRaw('m.item_id,i.name,i.unit,m.note,m.loss_stage,-sum(m.quantity) as lost,-sum(m.value) as value')
            ->groupBy('m.item_id','i.name','i.unit','m.note','m.loss_stage')->get();
        $active=$shifts->where('status','open')->mapWithKeys(fn($shift)=>[$shift->id=>$cash->totals($shift)]);
        $refunds = $request->user()->can('posManage',$case)
            ? DB::table('pos_refund_requests')->where('case_id',$case->id)->where('status','pending')->oldest('id')->limit(10)->get()
            : collect();
        $reviews = $request->user()->can('account',$case)
            ? DB::table('pos_tender_reviews')->whereIn('shift_id',$shifts->pluck('id'))->get()->groupBy('shift_id')
            : collect();
        $due = $daily->openDocuments($case)->where('kind','purchase')
            ->where('due_on','<=',today()->addDays(14)->toDateString())->orderBy('due_on')->get()
            ->filter(fn ($bill) => $bill->posted() && bccomp($bill->balance(),'0',2) > 0)->take(8);
        $suggestions = $request->user()->can('posManage',$case)
            ? DB::table('stock_suggestions as s')->join('stock_items as i','i.id','=','s.item_id')->where('s.case_id',$case->id)
                ->where('s.status','proposed')->latest('s.id')->limit(4)->get(['s.id','i.name'])
            : collect();
        return view('mostrador.overview',compact('case','date','gross','returns','tenders','shifts','pending','items','waste','active','refunds','reviews','due','suggestions','periodOpen')
            + ['sales'=>$sales->latest('id')->paginate(20)->withQueryString(),'key'=>(string)Str::uuid()]);
    }

    public function reviewTender(Request $request, CaseFile $case, int $shift)
    {
        Gate::authorize('account',$case);
        $data = $request->validate(['method'=>'required|in:cash,card,transfer',
            'observed'=>'required|decimal:0,2|min:0|max:10000000','evidence'=>'nullable|integer|min:1','note'=>'required|string|min:5|max:500']);
        DB::transaction(function () use ($request,$case,$shift,$data) {
            $turn = DB::table('pos_shifts')->where('case_id',$case->id)->lockForUpdate()->find($shift);
            abort_unless($turn,404);
            abort_unless($turn->status === 'closed' && $turn->closing,409,'Espera el cierre o la aprobación de Administración.');
            $expected = json_decode($turn->closing,true,512,JSON_THROW_ON_ERROR)['expected'][$data['method']];
            $evidence = isset($data['evidence']) ? $case->evidence()->findOrFail($data['evidence'])->id : null;
            if (in_array($data['method'],['card','transfer'],true) && $expected !== 0 && $evidence === null) {
                throw \Illuminate\Validation\ValidationException::withMessages(['evidence'=>'Vincula el respaldo bancario o del adquirente.']);
            }
            $record = ['user_id'=>$request->user()->id,'evidence_id'=>$evidence,'expected'=>$expected,
                'observed'=>Dinero::cents($data['observed']),'note'=>$data['note'],'updated_at'=>now(),'created_at'=>now()];
            DB::table('pos_tender_reviews')->upsert($record+['shift_id'=>$turn->id,'method'=>$data['method']],['shift_id','method'],
                ['user_id','evidence_id','expected','observed','note','updated_at']);
            $case->audit($request->user()->id,'caja.conciliacion',$case,['turno'=>$turn->id,'medio'=>$data['method'],'esperado'=>$expected,
                'observado'=>$record['observed'],'evidencia'=>$evidence,'nota'=>$data['note']]);
        },3);

        return back()->with('status','Revisión del medio de pago guardada.');
    }

    public function reconcile(Request $request,CaseFile $case,MayorOperativo $book)
    {
        Gate::authorize('account',$case);
        $data=$request->validate(['key'=>'required|uuid','on'=>'required|date_format:Y-m-d|before_or_equal:today',
            'gross'=>'required|decimal:0,2|gt:0|max:1000000','fee'=>'required|decimal:0,2|min:0|max:1000000',
            'evidence'=>'nullable|integer|min:1','note'=>'required|string|min:5|max:500']);
        DB::transaction(function () use($request,$case,$book,$data) {
            CaseFile::query()->lockForUpdate()->findOrFail($case->id);
            $ref='ADQ-'.$data['key'];
            if($case->movements()->where('reference',$ref)->exists()) return;
            $gross=Dinero::cents($data['gross']);
            $fee=Dinero::cents($data['fee']);
            abort_if($fee>=$gross,422,'La comisión debe ser inferior al abono bruto.');
            $period=$book->period($case,$data['on']);
            $account=$case->accounts()->where('code','1109')->value('id');
            $balance=DB::table('lines as l')->join('entries as e','e.id','=','l.entry_id')
                ->where('l.case_id',$case->id)->where('l.account_id',$account)->where('e.status','published')
                ->whereDate('e.posted_on','<=',$data['on'])->selectRaw('COALESCE(SUM(l.debit-l.credit),0) AS balance')->value('balance');
            abort_if($gross>Dinero::cents($balance),422,'El abono supera las tarjetas pendientes de liquidar.');
            $evidence=isset($data['evidence']) ? $case->evidence()->findOrFail($data['evidence'])->id : null;
            abort_if($case->scope==='real' && !$evidence,422,'Vincula el comprobante del adquirente.');
            $book->post($case,$request->user()->id,$data['on'],$ref,$data['note'],'other',
                ['1102'=>$gross-$fee,'5107'=>$fee],['1109'=>$gross],'card_settlement',null,$evidence);
        },3);
        return back()->with('status','Abono de tarjetas conciliado.');
    }

    public function history(CaseFile $case)
    {
        Gate::authorize('account',$case);
        $summaries=DB::table('pos_historical_summaries')->where('case_id',$case->id)->latest('id')->paginate(20);
        $files=$case->evidence()->orderBy('title')->get(['id','title']);
        return view('mostrador.history',compact('case','summaries','files')+['key'=>(string)Str::uuid()]);
    }

    public function saveHistory(Request $request,CaseFile $case,ResumenHistorico $history)
    {
        Gate::authorize('account',$case);
        $data=$request->validate(['key'=>'required|uuid','start'=>'required|date_format:Y-m-d','end'=>'required|date_format:Y-m-d|after_or_equal:start|before:today',
            'total'=>'required|decimal:0,2|gt:0|max:100000000','tax'=>'required|decimal:0,2|min:0|max:100000000','evidence'=>'required|integer|min:1',
            'method'=>'required|in:cash,transfer','coverage'=>'required|string|min:8|max:500']);
        $history->save($case,$request->user()->id,$data);
        return back()->with('status','Resumen respaldado y vinculado al diario.');
    }

    public function settings(CaseFile $case)
    {
        Gate::authorize('posManage',$case);
        $settings=DB::table('operations_settings')->where('case_id',$case->id)->first();
        $facts=json_decode($settings->facts ?? '{}',true);
        $registers=DB::table('pos_registers')->where('case_id',$case->id)->orderBy('name')->get();
        return view('mostrador.settings',compact('case','facts','registers','settings')+['fields'=>self::FACTS]);
    }

    public function saveSettings(Request $request,CaseFile $case)
    {
        Gate::authorize('posManage',$case);
        $data=$request->validate(['facts'=>'required|array','facts.*.status'=>'required|in:pending,estimated,documented',
            'facts.*.date'=>'nullable|date_format:Y-m-d','facts.*.source'=>'nullable|string|max:500','facts.*.responsible'=>'nullable|string|max:150',
            'facts.*.value'=>'nullable|string|max:1500']);
        $facts=array_intersect_key($data['facts'],self::FACTS);
        foreach($facts as $key=>$fact){
            if($fact['status']==='documented' && (empty($fact['date']) || empty($fact['source']) || empty($fact['value']) || empty($fact['responsible']))) {
                throw \Illuminate\Validation\ValidationException::withMessages(['facts.'.$key.'.source'=>'Los datos documentados requieren valor, fuente, fecha y responsable.']);
            }
        }
        DB::table('operations_settings')->upsert(['case_id'=>$case->id,'facts'=>json_encode($facts,JSON_THROW_ON_ERROR),'created_at'=>now(),'updated_at'=>now()],
            ['case_id'],['facts','updated_at']);
        $case->audit($request->user()->id,'operacion.ficha',$case);
        return back()->with('status','Datos de operación guardados.');
    }

    public function register(Request $request,CaseFile $case)
    {
        Gate::authorize('posManage',$case);
        $data=$request->validate(['name'=>'required|string|max:80','tolerance'=>'required|decimal:0,2|min:0|max:10000']);
        DB::table('pos_registers')->upsert(['case_id'=>$case->id,'name'=>$data['name'],'tolerance'=>Dinero::cents($data['tolerance'])],
            ['case_id','name'],['tolerance']);
        $case->audit($request->user()->id,'operacion.caja',$case,['caja'=>$data['name']]);
        return back()->with('status','Caja configurada.');
    }
}
