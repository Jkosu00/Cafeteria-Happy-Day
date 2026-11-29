<?php

namespace App\Http\Controllers;

use App\Http\Requests\CobrarRequest;
use App\Models\CaseFile;
use App\Services\Operacion\Caja;
use App\Services\Operacion\SolicitudesDevolucion;
use App\Services\Operacion\CobrarVenta;
use App\Services\Operacion\CobrarSaldo;
use App\Services\Operacion\DevolverVenta;
use App\Services\Operacion\DisponibilidadMostrador;
use App\Services\Operacion\Dinero;
use App\Services\Operacion\FacturacionAcademica;
use App\Services\Operacion\MayorOperativo;
use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

class MostradorController extends Controller
{
    public function index(Request $request,CaseFile $case,CobrarSaldo $debt,DisponibilidadMostrador $stock)
    {
        Gate::authorize('posSell',$case);
        $actor=$request->user()->id;
        $periodOpen=$case->periods()->where('status','open')->whereDate('starts_on','<=',today())->whereDate('ends_on','>=',today())->exists();
        $registers=DB::table('pos_registers')->where('case_id',$case->id)->where('active',true)->orderBy('name')->get();
        $shifts=DB::table('pos_shifts')->where('case_id',$case->id)->where('user_id',$actor)->latest('id')->limit(8)->get();
        $shift=$shifts->first(fn($item)=>in_array($item->status,['open','review'],true));
        $catalog = $stock->catalog($case);
        $items = $catalog->filter(fn ($item) => $item->active && $item->price !== null && $item->tax_kind !== 'pending')
            ->sortBy([['favorite', 'desc'], ['name', 'asc']]);
        $availability = $shift?->status === 'open' && $shift->business_on === today()->toDateString()
            ? $stock->forDisplay($case, $items, $catalog, $shift->business_on) : collect();
        $sales=DB::table('pos_sales')->where('case_id',$case->id)->where('user_id',$actor)->latest('id')->paginate(12);
        $labels=['cash'=>'Efectivo','card'=>'Tarjeta','transfer'=>'Transferencia','credit'=>'Crédito'];
        $openDebts=$shift?->status==='open' ? $debt->documents($case,$actor,$request->user()->can('posManage',$case))
            ->orderBy('due_on')->orderBy('id')->paginate(40, ['*'], 'abonos')->withQueryString() : collect();
        $receivers=DB::table('memberships as m')->join('users as u','u.id','=','m.user_id')->where('m.case_id',$case->id)
            ->where('m.user_id','!=',$actor)->whereNull('u.disabled_at')->where('m.role','cashier')->distinct()->orderBy('u.name')->get(['u.id','u.name']);
        return view('mostrador.index',compact('case','registers','shifts','shift','items','sales','labels','openDebts','receivers','periodOpen','availability')+['key'=>(string)Str::uuid()]);
    }

    public function open(Request $request,CaseFile $case,Caja $cash)
    {
        Gate::authorize('posSell',$case);
        $data=$request->validate(['register'=>'required|integer|min:1','opening'=>'required|decimal:0,2|min:0|max:1000000']);
        $cash->open($case,$request->user()->id,$data['register'],Dinero::cents($data['opening']));
        return back()->with('status','Turno abierto. Ya puedes cobrar.');
    }

    public function charge(CobrarRequest $request,CaseFile $case,CobrarVenta $sale)
    {
        $record=$sale->execute($case,$request->user()->id,$request->validated(),$request->user()->can('posManage',$case));
        return redirect()->route('pos.ticket',[$case,$record->id])->with('status','Venta registrada.');
    }

    public function collect(Request $request,CaseFile $case,CobrarSaldo $debt)
    {
        Gate::authorize('posSell',$case);
        $data=$request->validate(['shift'=>'required|integer|min:1','original'=>'required|integer|min:1','key'=>'required|uuid',
            'amount'=>'required|decimal:0,2|gt:0|max:1000000','method'=>'required|in:cash,transfer','evidence'=>'nullable|integer|min:1']);
        $debt->execute($case,$request->user()->id,$data,$request->user()->can('posManage',$case));
        return back()->with('status','Abono registrado y vinculado a la venta original.');
    }

    public function close(Request $request,CaseFile $case,int $shift,Caja $cash)
    {
        Gate::authorize('posSell',$case);
        $data=$request->validate(['cash'=>'required|decimal:0,2|min:0|max:10000000','card'=>'required|decimal:0,2|min:0|max:10000000',
            'transfer'=>'required|decimal:0,2|min:0|max:10000000','note'=>'nullable|string|max:500','receiver'=>'nullable|integer|min:1']);
        $counts=array_map(Dinero::cents(...),array_intersect_key($data,array_flip(['cash','card','transfer'])));
        $cash->close($case,$request->user()->id,$shift,$counts,$data['note'] ?? null,isset($data['receiver']) ? (int)$data['receiver'] : null);
        return back()->with('status','Conteo guardado. Revisa el cierre del turno.');
    }

    public function approve(Request $request,CaseFile $case,int $shift,Caja $cash)
    {
        Gate::authorize('posManage',$case);
        $data=$request->validate(['reason'=>'required|string|min:5|max:500']);
        $cash->approve($case,$request->user()->id,$shift,$data['reason']);
        return back()->with('status','Cierre revisado y aprobado.');
    }

    public function movement(Request $request,CaseFile $case,Caja $cash,MayorOperativo $book)
    {
        Gate::authorize('posManage',$case);
        $data=$request->validate(['shift'=>'required|integer|min:1','key'=>'required|uuid','kind'=>'required|in:deposit,withdraw,bank',
            'amount'=>'required|decimal:0,2|gt:0|max:1000000','reason'=>'required|string|min:5|max:500']);
        $cash->movement($case,$request->user()->id,$data,$book);
        return back()->with('status','Movimiento de efectivo guardado.');
    }

    public function requestRefund(Request $request, CaseFile $case,int $sale,SolicitudesDevolucion $refunds)
    {
        Gate::authorize('posSell',$case);
        $data = $request->validate(['line'=>'required|integer|min:1','key'=>'required|uuid',
            'quantity'=>'required|decimal:0,4|gt:0|max:10000','method'=>'required|in:cash,card,transfer',
            'disposition'=>'required|in:money,stock,waste','reason'=>'required|string|min:5|max:500']);
        $refunds->request($case,$request->user()->id,$sale,$data);

        return back()->with('status','Solicitud enviada a Administración.');
    }

    public function reviewRefund(Request $request,CaseFile $case,int $refund,SolicitudesDevolucion $refunds,DevolverVenta $returns)
    {
        Gate::authorize('posManage',$case);
        $data = $request->validate(['decision'=>'required|in:approved,rejected','reason'=>'required|string|min:5|max:500']);
        $refunds->review($case,$request->user()->id,$refund,$data,$returns);

        return back()->with('status','Decisión de devolución guardada.');
    }

    public function returns(Request $request,CaseFile $case,int $sale,DevolverVenta $returns)
    {
        Gate::authorize('posManage',$case);
        abort_unless(\App\Support\BusinessWorkspace::technical(),403);
        $data=$request->validate(['shift'=>'required|integer|min:1','line'=>'required|integer|min:1','key'=>'required|uuid',
            'quantity'=>'required|decimal:0,4|gt:0|max:10000','method'=>'required|in:cash,card,transfer',
            'disposition'=>'required|in:money,stock,waste','reason'=>'required|string|min:5|max:500']);
        $returns->execute($case,$request->user()->id,$sale,$data);
        return back()->with('status','Devolución vinculada a la venta.');
    }

    public function ticket(Request $request,CaseFile $case,int $sale)
    {
        $payload=$this->details($request,$case,$sale);
        return view('mostrador.ticket',$payload+['key'=>(string)Str::uuid()]);
    }

    public function pdf(Request $request,CaseFile $case,int $sale)
    {
        $data=$this->details($request,$case,$sale);
        $size=$request->boolean('thermal') ? [0,0,227,600] : 'a4';
        $options=new Options(['isRemoteEnabled'=>false]);
        $pdf=new Dompdf($options);
        $pdf->loadHtml(view('mostrador.print',$data)->render(),'UTF-8');
        $pdf->setPaper($size);
        $pdf->render();
        return response($pdf->output(),200,['Content-Type'=>'application/pdf','Content-Disposition'=>'attachment; filename="'.$data['sale']->reference.'.pdf"']);
    }

    public function json(Request $request,CaseFile $case,int $sale,int $document)
    {
        $this->details($request,$case,$sale);
        $record=DB::table('academic_documents')->where('case_id',$case->id)->where('sale_id',$sale)->find($document);
        abort_unless($record,404);
        return response()->json(['identifier'=>$record->identifier,'status'=>$record->status,'kind'=>$record->kind,
            'notice'=>FacturacionAcademica::LEGEND,'academic'=>json_decode($record->payload,true,512,JSON_THROW_ON_ERROR)],
            200,['Content-Disposition'=>'attachment; filename="'.$record->identifier.'.json"']);
    }

    public function simulate(Request $request,CaseFile $case)
    {
        Gate::authorize('posSimulate',$case);
        $mode=$request->validate(['mode'=>'required|in:accept,reject,delay'])['mode'];
        DB::transaction(function () use ($case,$mode) {
            CaseFile::query()->lockForUpdate()->findOrFail($case->id);
            DB::table('operations_settings')->upsert(['case_id'=>$case->id,'next_simulation'=>$mode,'created_at'=>now(),'updated_at'=>now()],
                ['case_id'],['next_simulation','updated_at']);
        },3);
        $case->audit($request->user()->id,'simulador.proximo_resultado',$case,['modo'=>$mode]);
        return back()->with('status','Modo de práctica guardado para el próximo comprobante.');
    }

    public function correct(Request $request,CaseFile $case,int $document,FacturacionAcademica $academic)
    {
        Gate::authorize('posSimulate',$case);
        $data=$request->validate(['action'=>'required|in:resume,correct,invalidate','reason'=>'required|string|min:5|max:500',
            'receiver'=>'nullable|string|max:140']);
        $academic->correct($case,$request->user()->id,$document,$data['action'],$data['reason'],$data['receiver'] ?? null);
        return back()->with('status','Evento académico registrado.');
    }

    private function details(Request $request,CaseFile $case,int $sale): array
    {
        abort_unless($request->user()->can('posSell',$case) || $request->user()->can('posInspect',$case),403);
        $record=DB::table('pos_sales')->where('case_id',$case->id)
            ->when(!$request->user()->can('posInspect',$case),fn($q)=>$q->where('user_id',$request->user()->id))->find($sale);
        abort_unless($record,404);
        $lines=DB::table('pos_sale_lines')->where('sale_id',$sale)->orderBy('id')->get();
        $tenders=DB::table('pos_tenders')->where('sale_id',$sale)->whereNull('return_id')->orderBy('id')->get();
        $returns=DB::table('pos_returns')->where('sale_id',$sale)->orderBy('id')->get();
        $refundRequests=DB::table('pos_refund_requests')->where('case_id',$case->id)->where('sale_id',$sale)->latest('id')->get();
        $documents=DB::table('academic_documents')->where('sale_id',$sale)->latest('id')->get();
        $events=DB::table('academic_events')->whereIn('document_id',$documents->pluck('id'))->orderBy('id')->get()->groupBy('document_id');
        return ['case'=>$case,'sale'=>$record,'lines'=>$lines,'tenders'=>$tenders,'returns'=>$returns,'documents'=>$documents,'events'=>$events,'refundRequests'=>$refundRequests,
            'methods'=>['cash'=>'Efectivo','card'=>'Tarjeta','transfer'=>'Transferencia','credit'=>'Crédito'],
            'legend'=>FacturacionAcademica::LEGEND];
    }
}
