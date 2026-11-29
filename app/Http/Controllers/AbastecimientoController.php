<?php

namespace App\Http\Controllers;

use App\Models\CaseFile;
use App\Services\Operacion\Compras;
use App\Services\Operacion\ControlExistencias;
use App\Services\Operacion\Dinero;
use App\Services\Operacion\Kardex;
use App\Services\Operacion\MayorOperativo;
use App\Services\Operacion\Reposicion;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class AbastecimientoController extends Controller
{
    public function index(CaseFile $case, Kardex $stock)
    {
        Gate::authorize('stockRead',$case);
        $items=DB::table('stock_items')->where('case_id',$case->id)->orderBy('name')->get();
        $locations=DB::table('stock_locations')->where('case_id',$case->id)->orderBy('name')->get();
        $suppliers=DB::table('stock_suppliers')->where('case_id',$case->id)->where('active',true)->orderBy('name')->get();
        $orders = DB::table('stock_orders')->where('case_id', $case->id)->whereIn('status', ['approved','partial'])
            ->orderBy('expected_on')->orderBy('id')->limit(8)->get();
        $today = today()->toDateString();
        $lots = $stock->lotsWithStatus($case, $today)->where('r.quantity','>',0)
            ->orderByRaw('r.expires_on NULLS LAST')->latest('r.id')->limit(12)->get();
        $usableLots = $stock->usable($case, null, $today)->where('ownership','own')
            ->orderByRaw('expires_on NULLS LAST')->orderBy('received_on')->orderBy('id')->limit(50)->get();
        $preparations = DB::table('stock_preparations')->where('case_id', $case->id)->where('status','<>','closed')
            ->oldest('id')->limit(8)->get();
        $counts=DB::table('stock_counts')->where('case_id',$case->id)->where('status','pending')->latest('id')->limit(25)->get();
        $held = $stock->reserved($case)->whereIn('r.lot_id',$lots->pluck('id'))->groupBy('r.lot_id')
            ->selectRaw('r.lot_id, SUM(r.quantity) as reserved')->pluck('reserved','lot_id');
        $free = $stock->freeLots($case,null,$today)->whereIn('stock_lots.id',$lots->pluck('id'))->get()->pluck('free_quantity','id');
        $recipes = DB::table('recipes')->where('case_id',$case->id)->whereNotNull('output_item_id')->orderByDesc('id')->get();
        $balances = DB::query()->fromSub($stock->freeLots($case,null,$today),'available_lots')->groupBy('item_id')
            ->selectRaw('item_id, sum(free_quantity) as balance')->pluck('balance','item_id');
        foreach ($recipes as $recipe) {
            $batches = null;
            foreach (json_decode($recipe->ingredients,true) as $part) {
                $limit = bcdiv((string)$balances->get($part['item'],'0'),$part['quantity'],0);
                if ($batches === null || bccomp($limit,$batches,0)<0) $batches = $limit;
            }
            $recipe->possible_yield = bcmul($batches ?? '0',$recipe->expected_yield,4);
        }
        return view('operacion.stock',compact('recipes','held','free')+compact('case','items','locations','suppliers','orders','lots','usableLots','preparations','counts')+
            ['key'=>(string)Str::uuid()]);
    }

    public function history(Request $request, CaseFile $case, string $kind, Kardex $stock)
    {
        Gate::authorize('stockRead', $case);
        $states = match ($kind) {
            'pedidos' => ['draft'=>'Borrador','approved'=>'Autorizado','partial'=>'Recepción parcial','received'=>'Recibido'],
            'partidas' => Kardex::LOT_STATES,
            'tandas' => ['preparing'=>'En preparación','yield_pending'=>'Rendimiento pendiente','ready'=>'Lista','closed'=>'Cerrada'],
        };
        $filters = $request->validate(['q'=>'nullable|string|max:120','on'=>'nullable|date_format:Y-m-d',
            'status'=>['nullable', \Illuminate\Validation\Rule::in(array_keys($states))]]);
        $term = $filters['q'] ?? null;
        $state = $filters['status'] ?? null;
        $canManage = $request->user()->can('posManage', $case);
        if ($kind === 'pedidos') {
            $query = DB::table('stock_orders as r')->join('stock_suppliers as s','s.id','=','r.supplier_id')
                ->selectRaw("r.id, s.name as label, r.expected_on as day, r.status, r.note as detail")
                ->when(! $canManage, fn ($q) => $q->where('r.status','<>','draft'))
                ->when($state, fn ($q) => $q->where('r.status', $state))
                ->when($filters['on'] ?? null, fn ($q,$day) => $q->where('r.expected_on', $day))
                ->when($term, fn ($q) => $q->where(function ($match) use ($term) {
                    $match->whereRaw('CAST(r.id AS TEXT) LIKE ?', ['%'.$term.'%'])->orWhere('s.name','ilike','%'.$term.'%')
                        ->orWhere('r.note','ilike','%'.$term.'%')
                        ->orWhereExists(fn ($lines) => $lines->from('stock_order_lines as l')->join('stock_items as i','i.id','=','l.item_id')
                            ->whereColumn('l.order_id','r.id')->where('i.name','ilike','%'.$term.'%')->selectRaw('1'));
                }));
        } elseif ($kind === 'partidas') {
            $query = DB::query()->fromSub($stock->lotsWithStatus($case, today()->toDateString()), 'r')
                ->join('stock_items as i','i.id','=','r.item_id')
                ->selectRaw('r.id,i.name as label,r.received_on as day,r.external_lot as detail,r.quantity,i.unit,r.expires_on,r.lot_status as status')
                ->when($state, fn ($q) => $q->where('r.lot_status', $state))
                ->when($filters['on'] ?? null, fn ($q,$day) => $q->where('r.received_on', $day))
                ->when($term, fn ($q) => $q->where(fn ($match) => $match->whereRaw('CAST(r.id AS TEXT) LIKE ?', ['%'.$term.'%'])
                    ->orWhere('i.name','ilike','%'.$term.'%')->orWhere('r.external_lot','ilike','%'.$term.'%')));
        } else {
            $query = DB::table('stock_preparations as r')->join('stock_items as i','i.id','=','r.item_id')
                ->selectRaw('r.id,r.label,CAST(r.created_at AS DATE) AS day,r.status,i.name AS detail,r.portions')
                ->when($state, fn ($q) => $q->where('r.status', $state))
                ->when($filters['on'] ?? null, fn ($q,$day) => $q->whereDate('r.created_at', $day))
                ->when($term, fn ($q) => $q->where(fn ($match) => $match->whereRaw('CAST(r.id AS TEXT) LIKE ?', ['%'.$term.'%'])
                    ->orWhere('i.name','ilike','%'.$term.'%')->orWhere('r.label','ilike','%'.$term.'%')));
        }
        $rows = $query->where('r.case_id',$case->id)->latest('r.id')->paginate(20)->withQueryString();

        return view('operacion.history', compact('case','kind','states','rows','filters'));
    }

    public function order(CaseFile $case,int $order)
    {
        Gate::authorize('stockRead',$case);
        $record=DB::table('stock_orders')->where('case_id',$case->id)->find($order);
        abort_unless($record,404);
        abort_if($record->status==='draft' && !request()->user()->can('posManage',$case),403);
        $items=DB::table('stock_items')->where('case_id',$case->id)->pluck('name','id');
        $supplier=DB::table('stock_suppliers')->where('case_id',$case->id)->find($record->supplier_id);
        $lines=DB::table('stock_order_lines')->where('order_id',$order)->get();
        $receipts=DB::table('stock_receipts')->where('case_id',$case->id)->where('order_id',$order)->latest('id')->get();
        $canValue = request()->user()->can('stockValue', $case);
        $invoices = $canValue
            ? DB::table('stock_invoices')->where('case_id',$case->id)->whereIn('receipt_id',$receipts->pluck('id'))->get()->keyBy('receipt_id')
            : collect();
        $locations=DB::table('stock_locations')->where('case_id',$case->id)->orderBy('name')->get();
        $evidence=request()->user()->can('account',$case) ? $case->evidence()->visibleTo(request()->user(), $case)->orderBy('title')->get(['id','title']) : collect();
        return view('operacion.order',compact('case','record','items','supplier','lines','receipts','invoices','locations','evidence')+['key'=>(string)Str::uuid()]);
    }

    public function createOrder(Request $request,CaseFile $case,Compras $purchases)
    {
        Gate::authorize('posManage',$case);
        $lines=$request->input('lines');
        if (is_array($lines)) {
            $request->merge(['lines'=>array_filter($lines, fn ($line) => !is_array($line) || array_filter($line, fn ($value) => filled($value)))]);
        }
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
        Gate::authorize('kitchenWork',$case);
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
            abort_unless($request->user()->can('account',$case) || (\App\Support\BusinessWorkspace::technical() && $request->user()->can('posManage',$case)),403);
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
        abort_unless($request->user()->can('account',$case) || (\App\Support\BusinessWorkspace::technical() && $request->user()->can('posManage',$case)),403);
        $data=$request->validate(['folio'=>'required|string|max:100','evidence'=>'nullable|integer|min:1',
            'on'=>'required|date_format:Y-m-d|before_or_equal:today','due_on'=>'required|date_format:Y-m-d|after_or_equal:on',
            'total'=>'required|decimal:0,2|gt:0|max:1000000']);
        $purchases->invoice($case,$request->user()->id,$receipt,$data);
        return back()->with('status','Factura vinculada. La cuenta por pagar está disponible en saldos.');
    }

    public function consignments(Request $request, CaseFile $case)
    {
        abort_unless($request->user()->can('stockRead',$case) || $request->user()->can('posSell',$case) || $request->user()->can('account',$case),403);
        $lots = DB::table('stock_lots as l')->join('stock_items as i','i.id','=','l.item_id')
            ->join('stock_suppliers as s','s.id','=','l.supplier_id')->where('l.case_id',$case->id)->where('l.ownership','consignment')
            ->orderByDesc('l.id')->paginate(30,['l.*','s.name as supplier','i.name as product','i.price','i.version','i.active']);
        $moves = DB::table('stock_moves')->whereIn('lot_id',$lots->pluck('id'))->groupBy('lot_id','kind')
            ->selectRaw('lot_id, kind, SUM(quantity) as total')->get()->groupBy('lot_id');
        $balances = DB::table('consignment_activity as a')->join('stock_lots as l','l.id','=','a.lot_id')
            ->join('stock_suppliers as s','s.id','=','l.supplier_id')->where('l.case_id',$case->id)->whereNull('a.settlement_id')
            ->groupBy('s.id','s.name')->selectRaw('s.id, s.name, SUM(a.due) as due, SUM(a.commission) as commission')->get();
        $settlements = DB::table('consignment_settlements')->where('case_id',$case->id)->latest('id')->paginate(20,['*'],'liquidaciones');
        $shift = DB::table('pos_shifts')->where('case_id',$case->id)->where('user_id',$request->user()->id)
            ->where('status','open')->whereDate('business_on',today())->value('id');
        return view('operacion.consignments',compact('case','lots','moves','balances','settlements','shift'));
    }

    public function terms(Request $request, CaseFile $case, int $lot, Kardex $stock)
    {
        Gate::authorize('posManage',$case);
        $data = $request->validate(['commission'=>'required|decimal:0,2|between:0,100']);
        DB::transaction(function () use ($case,$lot,$stock,$data,$request) {
            CaseFile::query()->lockForUpdate()->findOrFail($case->id);
            $row = $stock->lot($case,$lot);
            abort_unless($row->ownership === 'consignment' && $row->supplier_id,409);
            $rate = Dinero::cents($data['commission']);
            if ($row->commission_bps === $rate) return;
            abort_unless($row->commission_bps === null,409,'El acuerdo ya está registrado.');
            DB::table('stock_lots')->where('id',$lot)->update(['commission_bps'=>$rate]);
            $stock->move($case,$request->user()->id,$row->item_id,$lot,today()->toDateString(),'0',0,'agreement','ACUERDO-'.$lot,'Comisión en puntos básicos: '.$rate);
        },3);
        return back()->with('status','Comisión acordada registrada.');
    }

    public function settle(Request $request, CaseFile $case, int $supplier, Compras $purchases)
    {
        Gate::authorize('account',$case);
        $data = $request->validate(['key'=>'required|uuid','due_on'=>'required|date_format:Y-m-d|after_or_equal:today']);
        $purchases->settleConsignment($case,$request->user()->id,$supplier,$data);
        return back()->with('status','Cuenta por pagar registrada.');
    }

    public function trace(CaseFile $case,int $lot,Kardex $stock)
    {
        Gate::authorize('stockRead',$case);
        $record=$stock->lotsWithStatus($case, today()->toDateString())->where('r.id',$lot)->first();
        abort_unless($record,404);
        $item=DB::table('stock_items')->find($record->item_id);
        $moves=DB::table('stock_moves')->where('lot_id',$lot)->latest('id')->paginate(25);
        $movementEntries = DB::table('operational_sources as src')->join('entries as e','e.movement_id','=','src.movement_id')
            ->where('src.case_id',$case->id)->where('e.case_id',$case->id)->where('e.status','published')
            ->whereIn('src.reference',$moves->pluck('reference')->flatMap(fn ($ref)=>[$ref,$ref.'-MP',$ref.'-PT']))
            ->select('src.reference','e.id')->get()->groupBy('reference');
        $derived=DB::table('stock_preparations')->where('case_id',$case->id)->whereJsonContains('sources',[['lot'=>$lot]])->get();
        $descendants = $stock->relatedLots($case, $lot);
        $ancestors = $stock->relatedLots($case, $lot, true);
        $linked = DB::table('stock_lots')->whereIn('id', $descendants)->where('id', '<>', $lot)->get();
        $origins = DB::table('stock_lots as l')->leftJoin('stock_suppliers as s', 's.id', '=', 'l.supplier_id')
            ->leftJoin('stock_receipts as receipt','receipt.id','=','l.receipt_id')
            ->whereIn('l.id', $ancestors)->select('l.*', 's.name as supplier','receipt.order_id')->get();
        $sales=DB::table('pos_sale_lines as l')->join('pos_sales as s','l.sale_id','=','s.id')->where('s.case_id',$case->id)
            ->whereExists(function ($q) use ($descendants) {
                $q->selectRaw('1')->fromRaw("jsonb_array_elements(l.snapshot::jsonb->'allocations') allocation")
                    ->whereIntegerInRaw(DB::raw("(allocation->>'lot')::bigint"),$descendants);
            })
            ->select('s.id','s.reference','s.business_on','s.entry_id','l.id as line_id','l.snapshot')->get();
        $returns = DB::table('pos_returns')->where('case_id', $case->id)->whereIn('sale_line_id', $sales->pluck('line_id'))->get();
        $preparation=$record->preparation_id ? DB::table('stock_preparations')->where('case_id',$case->id)->find($record->preparation_id) : null;
        $locations=DB::table('stock_locations')->where('case_id',$case->id)->pluck('name','id');
        $receipt=$record->receipt_id ? DB::table('stock_receipts')->where('case_id',$case->id)->find($record->receipt_id) : null;
        $canFinance=request()->user()->can('stockValue',$case);
        return view('operacion.trace',compact('case','record','item','moves','movementEntries','derived','linked','origins','returns','sales','preparation','locations','receipt','canFinance')+['key'=>(string)Str::uuid()]);
    }

    public function control(Request $request,CaseFile $case,int $lot,string $action,Kardex $stock,ControlExistencias $control,Compras $purchases)
    {
        Gate::authorize(in_array($action,['block','supplier'],true) ? 'posManage' : 'kitchenWork',$case);
        $rules=['reason'=>'required|string|min:4|max:500'];
        if($action!=='block') $rules['quantity']=$action==='count' ? 'required|decimal:0,4|min:0|max:100000' : 'required|decimal:0,4|gt:0|max:100000';
        if(in_array($action,['waste','transfer','supplier'],true)) $rules['key']='required|uuid';
        if($action==='transfer') $rules['location']='required|integer|min:1';
        if($action==='waste') $rules['stage']=(\App\Support\BusinessWorkspace::technical() ? 'nullable' : 'required').'|in:storage,display,preparation,other';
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
        if (!$control->approveCount($case,$request->user()->id,$count)) {
            return back()->withErrors(['count'=>'La partida cambió después del conteo. Registra uno nuevo.']);
        }
        return back()->with('status','Conteo aprobado.');
    }

        public function preparation(CaseFile $case, int $preparation)
    {
        Gate::authorize('preparationRead', $case);
        $prep = DB::table('stock_preparations')->where('case_id',$case->id)->find($preparation);
        abort_unless($prep, 404);
        $sources = json_decode($prep->sources ?? '[]', true, 512, JSON_THROW_ON_ERROR);
        $outputs = DB::table('stock_lots')->where('case_id',$case->id)->where('preparation_id',$prep->id)->get(['id','quantity']);
        $item = DB::table('stock_items')->where('case_id',$case->id)->find($prep->item_id);

        $recipe = $prep->recipe_id ? DB::table('recipes')->where('case_id',$case->id)->find($prep->recipe_id) : null;
        $standardCost = $recipe ? DB::table('stock_preparations')->where('case_id',$case->id)
            ->where('recipe_id',$recipe->id)->oldest('id')->value('material_cost') : null;
        $variance = [];
        if ($recipe) {
            foreach (json_decode($recipe->ingredients,true) as $ingredient) {
                $variance[$ingredient['item']] = $ingredient + ['actual'=>'0'];
            }
            foreach ($sources as $source) {
                $id = $source['item'];
                if (!isset($variance[$id])) {
                    $extra = DB::table('stock_items')->where('case_id',$case->id)->find($id);
                    $variance[$id] = ['name'=>$extra->name,'unit'=>$extra->unit,'quantity'=>'0','actual'=>'0'];
                }
                $variance[$id]['actual'] = bcadd($variance[$id]['actual'],$source['quantity'],4);
            }
        }
        return view('operacion.preparation', compact('recipe','variance','standardCost')+compact('case','prep','sources','outputs','item'));
    }

    public function conversion(Request $request, CaseFile $case, int $preparation, MayorOperativo $book)
    {
        Gate::authorize('account', $case);
        $data = $request->validate(['amount'=>'required|decimal:0,2|min:0|max:100000','evidence'=>'required|integer|min:1']);
        DB::transaction(function () use ($request,$case,$preparation,$book,$data) {
            CaseFile::query()->lockForUpdate()->findOrFail($case->id);
            $prep = DB::table('stock_preparations')->where('case_id',$case->id)->lockForUpdate()->find($preparation);
            abort_unless($prep,404);
            abort_unless($prep->status==='ready' && $prep->conversion_cost===null,409,'La conversión ya está registrada o la tanda dejó de estar disponible.');
            $lots = DB::table('stock_lots')->where('case_id',$case->id)->where('preparation_id',$preparation);
            abort_unless((clone $lots)->count()===1,409,'La tanda ya tuvo movimientos. Ajusta el costo con respaldo desde Contabilidad.');
            $lot = (clone $lots)->first();
            $hasOutflow = DB::table('stock_moves')->where('case_id', $case->id)
                ->where('lot_id', $lot->id)->where('quantity', '<', 0)->exists();
            abort_unless(!$hasOutflow && bccomp($lot->quantity,$prep->portions,4)===0,409,
                'La tanda ya tuvo salidas. Prepara un ajuste respaldado en Contabilidad.');
            $evidence = $case->evidence()->visibleTo($request->user(), $case)->findOrFail($data['evidence']);
            $amount = Dinero::cents($data['amount']);
            if ($amount) {
                $day = today()->toDateString();
                $book->post($case,$request->user()->id,$day,'TANDA-'.$preparation.'-CONV','Conversión documentada de la tanda','other',
                    ['1104'=>$amount],['5103'=>$amount],'production',null,$evidence->id);
                DB::table('stock_lots')->where('id',$lot->id)->increment('value',$amount);
                DB::table('stock_moves')->insert(['case_id'=>$case->id,'lot_id'=>$lot->id,'item_id'=>$lot->item_id,
                    'user_id'=>$request->user()->id,'occurred_on'=>$day,'quantity'=>'0','value'=>$amount,
                    'kind'=>'conversion','reference'=>'TANDA-'.$preparation.'-CONV','note'=>'Asignación respaldada de conversión']);
            }
            DB::table('stock_preparations')->where('id',$preparation)->update(['conversion_cost'=>$amount,'updated_at'=>now()]);
            $case->audit($request->user()->id,'produccion.conversion',$case,['tanda'=>$preparation,'evidencia'=>$evidence->id,'importe'=>$amount]);
        },3);

        return back()->with('status','Conversión de la tanda registrada con respaldo.');
    }

    public function start(Request $request,CaseFile $case,ControlExistencias $control)
    {
        Gate::authorize('kitchenWork',$case);
        $data=$request->validate(['preparation_key'=>'nullable|uuid','output'=>'required|integer|min:1','location'=>'required|integer|min:1',
            'recipe_id'=>'nullable|integer|min:1','expected_yield'=>'nullable|decimal:0,4|gt:0|max:100000',
            'label'=>'required|string|max:120','ingredients'=>'required|array|min:1|max:35','ingredients.*.item'=>'nullable|integer|min:1',
            'ingredients.*.lot'=>'nullable|integer|min:1','ingredients.*.quantity'=>'required_with:ingredients.*.item|nullable|decimal:0,4|gt:0|max:100000']);
        $data['ingredients']=array_values(array_filter($data['ingredients'],fn($row)=>isset($row['item'])));
        abort_if(!$data['ingredients'],422,'Agrega al menos un insumo.');
        $control->start($case,$request->user()->id,$data);
        return back()->with('status','Preparación iniciada. Registra el rendimiento al terminar.');
    }

        public function finish(Request $request,CaseFile $case,int $preparation,ControlExistencias $control)
    {
        Gate::authorize('kitchenWork',$case);
        $data=$request->validate(['portions'=>'required|decimal:0,4|min:0|max:100000',
            'conversion'=>'nullable|decimal:0,2|min:0|max:100000','expires_on'=>'nullable|date_format:Y-m-d']);
        if(isset($data['conversion'])) Gate::authorize(\App\Support\BusinessWorkspace::technical() ? 'posManage' : 'account',$case);
        $control->finish($case,$request->user()->id,$preparation,$data);
        return back()->with('status','Rendimiento guardado.');
    }

        public function closePreparation(Request $request,CaseFile $case,int $preparation,ControlExistencias $control)
    {
        Gate::authorize('kitchenWork',$case);
        $data=$request->validate(['counted'=>'required|decimal:0,4|min:0|max:100000',
            'disposal'=>'nullable|decimal:0,4|min:0|max:100000','destination'=>'required|in:waste,internal,courtesy',
            'reason'=>'required|string|min:5|max:500','stage'=>'nullable|in:storage,display,preparation,other']);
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
                if ($prior && $components) {
                    $usedIn = DB::table('stock_items')->where('case_id', $case->id)
                        ->whereJsonContains('components', [['item' => (int) $prior->id]])
                        ->orderBy('name')->pluck('name');
                    if ($usedIn->isNotEmpty()) {
                        throw ValidationException::withMessages([
                            'component' => 'Este artículo ya se usa como componente en: '.$usedIn->implode(', ').'.',
                        ]);
                    }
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
