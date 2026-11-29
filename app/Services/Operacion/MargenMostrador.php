<?php

namespace App\Services\Operacion;

use App\Models\CaseFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class MargenMostrador
{
    public function forDay(CaseFile $case, string $date): Collection
    {
        return $this->forRange($case, $date, $date);
    }

    public function forRange(CaseFile $case, string $from, string $to): Collection
    {
        return $this->activity($case,$from,$to)
            ->join('stock_items as i', 'i.id', '=', 'activity.item_id')
            ->selectRaw('i.id, i.name, SUM(units) AS sold, SUM(revenue) AS revenue,
                SUM(cost) AS cost, SUM(waste) AS waste, SUM(refund) AS refunds,
                SUM(discount) AS discount, SUM(covered) AS covered, COUNT(*) AS lines')
            ->groupBy('i.id', 'i.name')->orderBy('i.name')->get();
    }

    public function activity(CaseFile $case,string $from,string $to): \Illuminate\Database\Query\Builder
    {
        $coverage = "CASE WHEN COALESCE(l.snapshot->>'cost_state',
            CASE WHEN l.snapshot->>'policy' IN ('tracked','none') THEN 'covered' ELSE 'partial' END)
            = 'covered' THEN 1 ELSE 0 END";

        $sales = DB::table('pos_sale_lines as l')->join('pos_sales as s', 's.id', '=', 'l.sale_id')
            ->join('entries as e','e.id','=','s.entry_id')->where('e.status','published')
            ->where('s.case_id', $case->id)->whereBetween('e.posted_on', [$from,$to])
            ->selectRaw("l.item_id, s.id AS sale_id, e.id AS entry_id, e.posted_on, l.id AS line_id, 0 AS return_id, l.quantity AS units, l.total - l.tax - COALESCE((l.snapshot->'consignment'->>'due')::bigint,0) AS revenue,
                l.cost AS cost, 0 AS waste, 0 AS refund, l.discount AS discount, $coverage AS covered");

        $returned = DB::table('pos_returns as r')->join('entries as e', 'e.id', '=', 'r.entry_id')
            ->where('r.case_id', $case->id)->where('e.status', 'published')->whereBetween('e.posted_on', [$from,$to]);
        $adjustments = DB::table('lines as j')->join('accounts as a', 'a.id', '=', 'j.account_id')
            ->joinSub((clone $returned)->select('r.entry_id'), 'posted', 'posted.entry_id', '=', 'j.entry_id')
            ->whereIn('a.code', ['5101', '5106'])->groupBy('j.entry_id')
            ->selectRaw("j.entry_id,
                SUM(CASE WHEN a.code = '5101' THEN (j.debit - j.credit) * 100 ELSE 0 END) AS cost,
                SUM(CASE WHEN a.code = '5106' THEN (j.debit - j.credit) * 100 ELSE 0 END) AS waste");

        $refunds = $returned->join('pos_sale_lines as l', 'l.id', '=', 'r.sale_line_id')
            ->leftJoin('consignment_activity as ca','ca.return_id','=','r.id')->leftJoinSub($adjustments, 'j', 'j.entry_id', '=', 'r.entry_id')
            ->selectRaw("l.item_id, r.sale_id, e.id AS entry_id, e.posted_on, l.id AS line_id, r.id AS return_id, -r.quantity AS units, r.tax - r.amount - COALESCE(ca.due,0) AS revenue,
                COALESCE(j.cost, 0) AS cost, COALESCE(j.waste, 0) AS waste,
                r.amount AS refund, 0 AS discount, $coverage AS covered");

        return DB::query()->fromSub($sales->unionAll($refunds), 'activity');
    }
}
