<?php

namespace App\Http\Controllers;

use App\Models\CaseFile;
use App\Services\Contabilidad\Libro;
use App\Services\Operacion\AnalisisMenu;
use App\Services\Operacion\Dinero;
use App\Services\Operacion\Kardex;
use App\Services\Operacion\MargenMostrador;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class GerenciaController extends Controller
{
    public function index(Request $request, CaseFile $case, Libro $book, MargenMostrador $margin, AnalisisMenu $menu, Kardex $stock)
    {
        $outermost = DB::transactionLevel() === 0;
        return DB::transaction(function () use ($outermost,$request,$case,$book,$margin,$menu,$stock) {
            if ($outermost) DB::statement('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ, READ ONLY');
            return $this->report($request,$case,$book,$margin,$menu,$stock);
        });
    }

    private function report(Request $request, CaseFile $case, Libro $book, MargenMostrador $margin, AnalisisMenu $menu, Kardex $stock)
    {
        $input = $request->validate(['period'=>'nullable|integer','item'=>'nullable|integer','family'=>'nullable|string|max:150',
            'price'=>'nullable|decimal:0,2|between:-100,500','cost'=>'nullable|decimal:0,2|between:-100,500',
            'volume'=>'nullable|decimal:0,2|between:-100,500','mixed'=>'nullable|decimal:0,2|min:0|max:999999999',
            'fixed_estimate'=>'nullable|decimal:0,2|min:0|max:999999999']);
        $periods = $case->periods()->orderByDesc('starts_on')->get();
        $period = empty($input['period']) ? $periods->first() : $periods->firstWhere('id',(int)$input['period']);
        abort_if(!empty($input['period']) && !$period,404);
        if (!$period) return view('gerencia',compact('case','periods','period'));
        $previous = $periods->first(fn ($p)=>$p->ends_on->lt($period->starts_on));
        $accounts = $book->accountActivity($case,array_filter([$period->id,$previous?->id]));
        $ledger = $this->totals($accounts->get($period->id,collect()));
        $before = $previous ? $this->totals($accounts->get($previous->id,collect())) : null;
        $from = $period->starts_on->toDateString();
        $to = $period->ends_on->toDateString();
        $activity = $margin->forRange($case,$from,$to);
        $catalog = DB::table('stock_items')->where('case_id',$case->id)
            ->where(fn ($q)=>$q->whereIn('id',$activity->pluck('id'))->orWhere(fn ($q)=>$q->where('active',true)
                ->whereNotNull('price')->where('tax_kind','<>','pending')->whereDate('created_at','<=',$to)))
            ->orderBy('name')->get(['id','name','family']);
        $families = $catalog->pluck('family')->filter()->unique()->sort();
        $family = $input['family'] ?? null;
        $analysis = $menu->evaluate($family ? $catalog->where('family',$family) : $catalog,$activity);
        $rows = $analysis['rows'];
        if (!empty($input['item'])) $rows = $rows->where('id',(int)$input['item']);
        $topUnits = $rows->filter(fn ($r)=>$r->sold>0)->sortByDesc('sold')->first();
        $topGross = $rows->filter(fn ($r)=>$r->covered && $r->gross>0)->sortByDesc('gross')->first();
        $gap = $ledger['sales'] - (int)$activity->sum('revenue');
        $costGap = $ledger['cost'] - (int)$activity->sum('cost');
        $units = $activity->reduce(fn ($sum,$r)=>bcadd($sum,(string)$r->sold,4),'0');
        $pool = $ledger['expenses']-$ledger['loss']-$ledger['fees'];
        $mixed = Dinero::cents($input['mixed'] ?? 0);
        $baseFixed = $pool-$mixed;
        $fixed = isset($input['fixed_estimate']) ? Dinero::cents($input['fixed_estimate']) : $baseFixed;
        $variable = $ledger['cost']+$ledger['loss']+$ledger['fees']+$mixed;
        $reason = match (true) {
            $gap!==0 || $costGap!==0 => 'Hay ventas o costos del mayor sin desglose conciliado por producto.',
            $activity->contains(fn ($r)=>$r->covered!=$r->lines || $r->sold<0) => 'Hay costos incompletos o unidades netas negativas.',
            $mixed>$pool => 'La parte variable asignada supera los gastos que se pueden distribuir.',
            default => null,
        };
        $scenario = $reason ? ['status'=>$reason,'money'=>null,'units'=>null,'points'=>[]]
            : $menu->scenario($units,$ledger['sales'],$variable,$fixed,$input);
        $today = today()->toDateString();
        $lots = DB::query()->fromSub($stock->lotsWithStatus($case,$today),'lot')->where('quantity','>',0)
            ->groupBy('lot_status')->selectRaw('lot_status, count(*) as lots')->pluck('lots','lot_status');
        $stockValue = (int)DB::table('stock_lots')->where('case_id',$case->id)->where('ownership','own')->sum('value');
        $orders = DB::table('customer_orders')->where('case_id',$case->id)->whereIn('status',['pending','confirmed','preparing','ready'])->count();
        $debts = DB::table('lines as l')->join('accounts as a','a.id','=','l.account_id')->join('entries as e','e.id','=','l.entry_id')
            ->where('l.case_id',$case->id)->where('e.status','published')->whereDate('e.posted_on','<=',$to)
            ->whereIn('a.code',['1103','2101'])->groupBy('a.code')->selectRaw('a.code,SUM((l.debit-l.credit)*100) AS balance')->pluck('balance','code');
        $documents = empty($input['item']) ? null : $margin->activity($case,$from,$to)->whereIn('item_id',$rows->pluck('id'))
            ->orderByDesc('posted_on')->orderByDesc('entry_id')->orderByDesc('line_id')->paginate(10,['*'],'documentos')->withQueryString();
        $entries = !$request->user()->can('bookRead',$case) ? null : $period->entries()->where('status','published')->orderByDesc('posted_on')->orderByDesc('id')
            ->paginate(12,['id','number','posted_on','description'],'asientos')->withQueryString();
        return view('gerencia',compact('case','periods','period','previous','ledger','before','catalog','families','analysis','rows',
            'topUnits','topGross','gap','costGap','pool','baseFixed','fixed','variable','scenario','lots','stockValue','orders','debts','entries','documents'));
    }

    private function totals(Collection $accounts): array
    {
        $codes = $accounts->keyBy('code');
        $net = fn ($code)=>(int)($codes->get($code)->net ?? 0);
        $sales = -$net('4101');
        $cost = $net('5101');
        $expenses = (int)$accounts->where('group','expense')->sum('net')-$cost;
        return ['sales'=>$sales,'cost'=>$cost,'gross'=>$sales-$cost,'expenses'=>$expenses,'operating'=>$sales-$cost-$expenses,
            'cash'=>(int)$accounts->whereIn('code',['1101','1102'])->sum('movement'),'loss'=>$net('5106'),'fees'=>$net('5107')];
    }
}
