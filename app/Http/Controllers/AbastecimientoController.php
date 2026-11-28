<?php

namespace App\Http\Controllers;

use App\Models\CaseFile;
use App\Services\Operacion\Compras;
use App\Services\Operacion\ControlExistencias;
use App\Services\Operacion\Dinero;
use App\Services\Operacion\Kardex;
use App\Services\Operacion\Reposicion;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class AbastecimientoController extends Controller
{
    public function index(CaseFile $case)
    {
        Gate::authorize('stockOperate',$case);
        $items=DB::table('stock_items')->where('case_id',$case->id)->orderBy('name')->get();
        $locations=DB::table('stock_locations')->where('case_id',$case->id)->orderBy('name')->get();
        $suppliers=DB::table('stock_suppliers')->where('case_id',$case->id)->where('active',true)->orderBy('name')->get();
        $orders=DB::table('stock_orders')->where('case_id',$case->id)->when(!request()->user()->can('posManage',$case),
            fn($q)=>$q->whereIn('status',['approved','partial','received']))->latest('id')->limit(35)->get();
        $lots=DB::table('stock_lots')->where('case_id',$case->id)->where('quantity','>',0)->latest('id')->limit(45)->get();
        $preparations=DB::table('stock_preparations')->where('case_id',$case->id)->latest('id')->limit(20)->get();
        $counts=DB::table('stock_counts')->where('case_id',$case->id)->where('status','pending')->latest('id')->limit(25)->get();
        return view('operacion.stock',compact('case','items','locations','suppliers','orders','lots','preparations','counts')+
            ['key'=>(string)Str::uuid()]);
    }

    public function order(CaseFile $case,int $order)
    {
        Gate::authorize('stockOperate',$case);
        $record=DB::table('stock_orders')->where('case_id',$case->id)->find($order);
        abort_unless($record,404);
        abort_if($record->status==='draft' && !request()->user()->can('posManage',$case),403);
        $items=DB::table('stock_items')->where('case_id',$case->id)->pluck('name','id');
        $supplier=DB::table('stock_suppliers')->where('case_id',$case->id)->find($record->supplier_id);
        $lines=DB::table('stock_order_lines')->where('order_id',$order)->get();
        $receipts=DB::table('stock_receipts')->where('case_id',$case->id)->where('order_id',$order)->latest('id')->get();
        $invoices=DB::table('stock_invoices')->where('case_id',$case->id)->whereIn('receipt_id',$receipts->pluck('id'))->get()->keyBy('receipt_id');
        $locations=DB::table('stock_locations')->where('case_id',$case->id)->orderBy('name')->get();
        $evidence=$case->evidence()->orderBy('title')->get(['id','title']);
        return view('operacion.order',compact('case','record','items','supplier','lines','receipts','invoices','locations','evidence')+['key'=>(string)Str::uuid()]);
    }

    public function createOrder(Request $request,CaseFile $case,Compras $purchases)
    {
        Gate::authorize('posManage',$case);
        $data=$request->validate(['supplier'=>'required|integer|min:1','expected_on'=>'required|date_format:Y-m-d',
            'note'=>'nullable|string|max:500','lines'=>'required|array|min:1|max:35','lines.*.item'=>'required|integer|min:1|distinct',
            'lines.*.quantity'=>'required|decimal:0,4|gt:0|max:100000','lines.*.price'=>'required|decimal:0,2|min:0|max:100000']);
        return redirect()->route('stock.order',[$case,$purchases->order($case,$request->user()->id,$data)])->with('status','Pedido preparado.');
    }

    public function approveOrder(Request $request,CaseFile $case,int $order,Compras $purchases)
    {
        Gate::authorize('posManage',$case);
        $purchases->approve($case,$request->user()->id,$order);
        return back()->with('status','Pedido autorizado para recibir.');
    }

    public function receive(Request $request,CaseFile $case,int $order,Compras $purchases)
    {
        Gate::authorize('stockOperate',$case);
        $data=$request->validate(['key'=>'required|uuid','location'=>'required|integer|min:1','on'=>'required|date_format:Y-m-d|before_or_equal:today',
            'lines'=>'required|array|min:1|max:60','lines.*.item'=>'required|integer|min:1',
            'lines.*.accepted'=>'required|decimal:0,4|min:0|max:100000','lines.*.rejected'=>'nullable|decimal:0,4|min:0|max:100000',
            'lines.*.actual_price'=>'nullable|decimal:0,2|min:0|max:100000','lines.*.ownership'=>'nullable|in:own,consignment',
            'lines.*.external_lot'=>'nullable|string|max:100','lines.*.expires_on'=>'nullable|date_format:Y-m-d','lines.*.reason'=>'nullable|string|max:300',
            'combined'=>'nullable|boolean','invoice.folio'=>'required_if:combined,1|nullable|string|max:100',
            'invoice.total'=>'required_if:combined,1|nullable|decimal:0,2|gt:0|max:1000000',
            'invoice.due_on'=>'required_if:combined,1|nullable|date_format:Y-m-d|after_or_equal:on','invoice.evidence'=>'nullable|integer|min:1']);
        if (collect($data['lines'])->contains(fn($line)=>isset($line['actual_price']))) Gate::authorize('posManage',$case);
        if(!empty($data['combined'])) {
            abort_unless($request->user()->can('account',$case) || $request->user()->can('posManage',$case),403);
            DB::transaction(function() use($case,$request,$purchases,$order,$data){
                $id=$purchases->receive($case,$request->user()->id,$order,$data);
                if(!DB::table('stock_invoices')->where('receipt_id',$id)->where('folio',$data['invoice']['folio'])->exists()) {
                    $purchases->invoice($case,$request->user()->id,$id,$data['invoice']+['on'=>$data['on']]);
                }
            },3);
        }else{
            $purchases->receive($case,$request->user()->id,$order,$data);
        }
        return back()->with('status','Entrega registrada. Revisa las cantidades pendientes.');
    }

    public function invoice(Request $request,CaseFile $case,int $receipt,Compras $purchases)
    {
        abort_unless($request->user()->can('account',$case) || $request->user()->can('posManage',$case),403);
        $data=$request->validate(['folio'=>'required|string|max:100','evidence'=>'nullable|integer|min:1',
            'on'=>'required|date_format:Y-m-d|before_or_equal:today','due_on'=>'required|date_format:Y-m-d|after_or_equal:on',
            'total'=>'required|decimal:0,2|gt:0|max:1000000']);
        $purchases->invoice($case,$request->user()->id,$receipt,$data);
        return back()->with('status','Factura vinculada. La cuenta por pagar está disponible en saldos.');
    }

    public function trace(CaseFile $case,int $lot)
    {
        Gate::authorize('stockOperate',$case);
        $record=DB::table('stock_lots')->where('case_id',$case->id)->find($lot);
        abort_unless($record,404);
        $item=DB::table('stock_items')->find($record->item_id);
        $moves=DB::table('stock_moves')->where('lot_id',$lot)->latest('id')->paginate(25);
        $derived=DB::table('stock_preparations')->where('case_id',$case->id)->whereJsonContains('sources',[['lot'=>$lot]])->get();
        $linked=DB::table('stock_lots')->where('case_id',$case->id)
            ->where(fn($q)=>$q->whereIn('preparation_id',$derived->pluck('id'))->orWhere('origin_id',$lot))->get();
        $sales=DB::table('pos_sale_lines as l')->join('pos_sales as s','l.sale_id','=','s.id')->where('s.case_id',$case->id)
            ->where(function($q)use($linked,$lot){foreach([$lot,...$linked->pluck('id')->all()] as $id) $q->orWhereJsonContains('l.snapshot->allocations',[['lot'=>$id]]);})
            ->select('s.id','s.reference','s.business_on','l.snapshot')->get();
        $preparation=$record->preparation_id ? DB::table('stock_preparations')->where('case_id',$case->id)->find($record->preparation_id) : null;
        $locations=DB::table('stock_locations')->where('case_id',$case->id)->pluck('name','id');
        $receipt=$record->receipt_id ? DB::table('stock_receipts')->where('case_id',$case->id)->find($record->receipt_id) : null;
        $canFinance=request()->user()->can('posInspect',$case);
        return view('operacion.trace',compact('case','record','item','moves','derived','linked','sales','preparation','locations','receipt','canFinance')+['key'=>(string)Str::uuid()]);
    }

    public function control(Request $request,CaseFile $case,int $lot,string $action,Kardex $stock,ControlExistencias $control,Compras $purchases)
    {
        Gate::authorize('stockOperate',$case);
        if(in_array($action,['block','supplier'],true)) Gate::authorize('posManage',$case);
        $rules=['reason'=>'required|string|min:4|max:500'];
        if($action!=='block') $rules['quantity']=$action==='count' ? 'required|decimal:0,4|min:0|max:100000' : 'required|decimal:0,4|gt:0|max:100000';
        if(in_array($action,['waste','transfer','supplier'],true)) $rules['key']='required|uuid';
        if($action==='transfer') $rules['location']='required|integer|min:1';
        if($action==='supplier') {
            $rules['on']='required|date_format:Y-m-d|before_or_equal:today';
            $rules['evidence']='nullable|integer|min:1';
        }
        $data=$request->validate($rules)+['action'=>$action];
        $actor=$request->user()->id;
        match($action){
            'block'=>$stock->block($case,$actor,$lot,$data['reason']),
            'count'=>$control->count($case,$actor,$lot,$data),
            'supplier'=>$purchases->returnToSupplier($case,$actor,$lot,$data),
            default=>$control->move($case,$actor,$lot,$data),
        };
        return back()->with('status','Movimiento o revisión de existencias guardado.');
    }

    public function approveCount(Request $request,CaseFile $case,int $count,ControlExistencias $control)
    {
        Gate::authorize('posManage',$case);
        $control->approveCount($case,$request->user()->id,$count);
        return back()->with('status','Conteo aprobado.');
    }

    public function start(Request $request,CaseFile $case,ControlExistencias $control)
    {
        Gate::authorize('stockOperate',$case);
        $data=$request->validate(['output'=>'required|integer|min:1','location'=>'required|integer|min:1',
            'label'=>'required|string|max:120','ingredients'=>'required|array|min:1|max:35','ingredients.*.item'=>'nullable|integer|min:1',
            'ingredients.*.lot'=>'nullable|integer|min:1','ingredients.*.quantity'=>'required_with:ingredients.*.item|nullable|decimal:0,4|gt:0|max:100000']);
        $data['ingredients']=array_values(array_filter($data['ingredients'],fn($row)=>isset($row['item'])));
        abort_if(!$data['ingredients'],422,'Agrega al menos un insumo.');
        $control->start($case,$request->user()->id,$data);
        return back()->with('status','Preparación iniciada. Registra el rendimiento al terminar.');
    }

    public function finish(Request $request,CaseFile $case,int $preparation,ControlExistencias $control)
    {
        Gate::authorize('stockOperate',$case);
        $data=$request->validate(['portions'=>'required|decimal:0,4|min:0|max:100000',
            'conversion'=>'nullable|decimal:0,2|min:0|max:100000','expires_on'=>'nullable|date_format:Y-m-d']);
        if(isset($data['conversion'])) Gate::authorize('posManage',$case);
        $control->finish($case,$request->user()->id,$preparation,$data);
        return back()->with('status','Rendimiento guardado.');
    }

    public function closePreparation(Request $request,CaseFile $case,int $preparation,ControlExistencias $control)
    {
        Gate::authorize('stockOperate',$case);
        $data=$request->validate(['counted'=>'required|decimal:0,4|min:0|max:100000',
            'disposal'=>'nullable|decimal:0,4|min:0|max:100000','destination'=>'required|in:waste,internal,courtesy',
            'reason'=>'required|string|min:5|max:500']);
        $control->closePreparation($case,$request->user()->id,$preparation,$data);
        return back()->with('status','Tanda conciliada y cierre guardado.');
    }

    public function suggestions(CaseFile $case)
    {
        Gate::authorize('posManage',$case);
        $products=DB::table('stock_items')->where('case_id',$case->id)->where('active',true)->where('policy','!=','none')->orderBy('name')->get();
        $suppliers=DB::table('stock_suppliers')->where('case_id',$case->id)->where('active',true)->orderBy('name')->get();
        $records=DB::table('stock_suggestions')->where('case_id',$case->id)->latest('id')->paginate(10);
        return view('operacion.replenish',compact('case','products','suppliers','records'));
    }

    public function suggest(Request $request,CaseFile $case,Reposicion $supply)
    {
        Gate::authorize('posManage',$case);
        $data=$request->validate(['item'=>'required|integer|min:1','supplier'=>'required|integer|min:1',
            'arrival'=>'required|date_format:Y-m-d|after_or_equal:today','end'=>'required|date_format:Y-m-d|after:today',
            'method'=>'nullable|in:manual,preparations','daily'=>'nullable|decimal:0,4|min:0|max:100000',
            'prepared_item'=>'nullable|integer|min:1','forecast_portions'=>'nullable|decimal:0,4|min:0|max:100000',
            'safety'=>'required|decimal:0,4|min:0|max:100000',
            'reserved'=>'nullable|decimal:0,4|min:0|max:100000','limit'=>'nullable|decimal:0,4|min:0|max:100000',
            'price'=>'nullable|decimal:0,2|min:0|max:100000','budget'=>'nullable|decimal:0,2|min:0|max:1000000',
            'source'=>'required|string|min:5|max:500']);
        $id=$supply->save($case,$request->user()->id,$data);
        return redirect(route('stock.suggestions',$case).'#sugerencia-'.$id)->with('status','Sugerencia y cálculo guardados.');
    }

    public function decide(Request $request,CaseFile $case,int $suggestion,Reposicion $supply)
    {
        Gate::authorize('posManage',$case);
        $data=$request->validate(['status'=>'required|in:accepted,delayed,discarded','packs'=>'nullable|integer|min:1|max:100000',
            'reason'=>'required|string|min:5|max:500']);
        $supply->decide($case,$request->user()->id,$suggestion,$data);
        return back()->with('status','Decisión de compra guardada.');
    }

    public function catalog(CaseFile $case)
    {
        Gate::authorize('posManage',$case);
        $items=DB::table('stock_items')->where('case_id',$case->id)->orderBy('name')->get();
        $suppliers=DB::table('stock_suppliers')->where('case_id',$case->id)->orderBy('name')->get();
        $links=DB::table('stock_supply_links')->whereIn('item_id',$items->pluck('id'))->get()->groupBy('item_id');
        $locations=DB::table('stock_locations')->where('case_id',$case->id)->orderBy('name')->get();
        return view('operacion.catalog',compact('case','items','suppliers','links','locations'));
    }

    public function catalogSave(Request $request,CaseFile $case,string $kind,Kardex $stock)
    {
        Gate::authorize('posManage',$case);
        if($kind==='location'){
            $name=$request->validate(['name'=>'required|string|max:100'])['name'];
            DB::table('stock_locations')->insertOrIgnore(['case_id'=>$case->id,'name'=>$name]);
        } elseif($kind==='supplier'){
            $data=$request->validate(['name'=>'required|string|max:140','mode'=>'required|in:delivery,pickup','lead_days'=>'required|integer|min:0|max:60',
                'schedule'=>'nullable|array','schedule.*'=>'integer|between:1,7|distinct','source'=>'required|string|max:500','active'=>'required|boolean']);
            $data['schedule']=json_encode($data['schedule'] ?? [],JSON_THROW_ON_ERROR);
            DB::table('stock_suppliers')->upsert($data+['case_id'=>$case->id],['case_id','name'],['mode','lead_days','schedule','source','active']);
        } else {
            $data=$request->validate(['name'=>'required|string|max:120','sku'=>'required|string|max:40','family'=>'required|string|max:40','unit'=>'required|string|max:32',
                'purchase_unit'=>'nullable|string|max:32','pack'=>'required|decimal:0,4|gt:0|max:10000','policy'=>'required|in:tracked,periodic,none',
                'tax_kind'=>'required|in:pending,taxed,exempt,excluded','tax_percent'=>'nullable|decimal:0,2|min:0|max:100',
                'price'=>'nullable|decimal:0,2|gt:0|max:100000','active'=>'required|boolean','favorite'=>'required|boolean',
                'source'=>'required|string|max:500','component'=>'nullable|array','component.*.item'=>'nullable|integer|min:1',
                'component.*.quantity'=>'required_with:component.*.item|nullable|decimal:0,4|gt:0|max:1000',
                'preferred'=>'nullable|integer|min:1','alternate'=>'nullable|integer|min:1|different:preferred']);
            DB::transaction(function() use($case,$request,$stock,$data){
                CaseFile::query()->lockForUpdate()->findOrFail($case->id);
                $prior=DB::table('stock_items')->where('case_id',$case->id)->where('sku',$data['sku'])->first();
                if($prior && $prior->policy!==$data['policy'] && DB::table('stock_lots')->where('item_id',$prior->id)->where('quantity','>',0)->exists()) {
                    throw ValidationException::withMessages(['policy'=>'Haz el corte y concilia la existencia antes de cambiar el método.']);
                }
                $components=[];
                foreach($data['component'] ?? [] as $part){
                    if(empty($part['item'])) continue;
                    $component=$stock->item($case,$part['item']);
                    abort_if($component->components || $component->id===$prior?->id,422,'Usa componentes simples que no formen un ciclo.');
                    $components[]=['item'=>$component->id,'quantity'=>$part['quantity']];
                }
                if($data['tax_kind']==='taxed' && !isset($data['tax_percent'])){
                    throw ValidationException::withMessages(['tax_percent'=>'Indica la tasa validada para el artículo.']);
                }
                $saved=array_intersect_key($data,array_flip(['name','sku','family','unit','purchase_unit','pack','policy','tax_kind','active','favorite','source']));
                $saved+=['tax_bps'=>$data['tax_kind']==='pending' ? null : ($data['tax_kind']==='taxed' ? Dinero::cents($data['tax_percent']) : 0),
                    'price'=>isset($data['price']) ? Dinero::cents($data['price']) : null,
                    'components'=>$components ? json_encode($components,JSON_THROW_ON_ERROR) : null,
                    'version'=>($prior->version ?? 0)+1,'updated_at'=>now()];
                if($prior) DB::table('stock_items')->where('id',$prior->id)->update($saved);
                $id=$prior?->id ?? DB::table('stock_items')->insertGetId($saved+['case_id'=>$case->id,'created_at'=>now()]);
                DB::table('stock_supply_links')->where('item_id',$id)->delete();
                foreach(['preferred','alternate'] as $level){
                    if(empty($data[$level])) continue;
                    $supplier=DB::table('stock_suppliers')->where('case_id',$case->id)->where('active',true)->find($data[$level]);
                    abort_unless($supplier,404);
                    DB::table('stock_supply_links')->insert(['item_id'=>$id,'supplier_id'=>$supplier->id,'preferred'=>$level==='preferred']);
                }
                $case->audit($request->user()->id,'inventario.catalogo',$case,['sku'=>$data['sku'],'version'=>$saved['version']]);
            },3);
        }
        return back()->with('status','Catálogo actualizado.');
    }
}
