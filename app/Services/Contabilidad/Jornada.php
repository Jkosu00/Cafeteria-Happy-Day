<?php

namespace App\Services\Contabilidad;

use App\Models\CaseFile;
use App\Models\Period;
use Illuminate\Support\Facades\DB;

class Jornada
{
    public function __construct(private RegistroDiario $daily) {}

    public function panel(CaseFile $case,?int $periodId): array
    {
        $periods=$case->periods()->latest('starts_on')->limit(12)->get();
        $period=$periodId ? $case->periods()->findOrFail($periodId) : $periods->first();
        $openToday=$periods->contains(fn($p)=>$p->starts_on->lte(today()) && $p->ends_on->gte(today()) && $p->status==='open');
        $recent=$period ? $period->entries()->with('movement.dailyOperation')->where('status','<>','discarded')
            ->orderByDesc('posted_on')->orderByDesc('id')->limit(8)->get() : collect();
        $balances=$this->daily->openDocuments($case)->whereHas('movement.entries',fn($q)=>$q->where('status','published')->whereNull('reverses_id'))
            ->get()->filter(fn($row)=>$row->posted() && bccomp($row->balance(),'0',2)>0);
        $payables=$balances->whereIn('kind',['purchase','expense']);
        $receivables=$balances->where('kind','sale');
        $deadlineWindow=$balances->filter(fn($row)=>$row->due_on?->lte(today()->addDays(14)));
        $lateCount=$deadlineWindow->filter(fn($row)=>$row->due_on->lt(today()))->count();
        $deadlines=$deadlineWindow->sortBy('due_on')->take(6);
        $vendorDue=$deadlineWindow->whereIn('kind',['purchase','expense'])->groupBy('party')
            ->map(fn($rows)=>round($rows->sum(fn($row)=>(float)$row->balance()),2))->sortDesc()->take(8);
        $timeline=$this->monthSummary($case,$periods->sortBy('starts_on')->values()->take(-6));
        $cash=$period ? $this->cashEvolution($case,$period) : [];
        $review=$case->periods()->where('review_required',true)->count();
        $unresolved=$period ? $case->movements()->where('period_id',$period->id)->unresolved()->count() : 0;
        return compact('periods','period','openToday','recent','payables','receivables','deadlines','lateCount','vendorDue','timeline','cash','review','unresolved');
    }

    private function monthSummary(CaseFile $case,$periods): array
    {
        $data=DB::table('lines as l')->join('entries as e','e.id','=','l.entry_id')->join('accounts as a','a.id','=','l.account_id')
            ->where('l.case_id',$case->id)->where('e.status','published')->whereIn('e.period_id',$periods->pluck('id'))
            ->whereIn('a.group',['income','expense'])->selectRaw("e.period_id,a.group,SUM(l.credit-l.debit) AS net")
            ->groupBy('e.period_id','a.group')->get()->groupBy('period_id');
        return $periods->filter(fn($p)=>$data->has($p->id))->map(function($p) use($data){
            $items=$data->get($p->id)->keyBy('group');
            return ['label'=>ucfirst($p->starts_on->locale('es')->translatedFormat('M Y')),'income'=>(float)($items->get('income')->net ?? 0),
                'expense'=>-(float)($items->get('expense')->net ?? 0),'period'=>$p->id];
        })->values()->all();
    }

    private function cashEvolution(CaseFile $case,Period $period): array
    {
        if ($case->scope==='demo' && $period->starts_on->toDateString()==='2026-09-01') return [];
        $query=DB::table('lines as l')->join('entries as e','e.id','=','l.entry_id')->join('accounts as a','a.id','=','l.account_id')
            ->where('l.case_id',$case->id)->where('e.status','published')->whereIn('a.code',['1101','1102']);
        $rows=$query->where('e.period_id',$period->id)->selectRaw('e.posted_on, SUM(l.debit-l.credit) AS net')->groupBy('e.posted_on')->orderBy('e.posted_on')->get();
        $running=$this->cashOpening($case,$period);
        return $rows->map(function($row) use(&$running){
            $running=bcadd($running,(string)$row->net,2);
            return ['label'=>\Carbon\Carbon::parse($row->posted_on)->format('d/m'),'cash'=>(float)$running];
        })->all();
    }

    private function cashOpening(CaseFile $case,Period $period): string
    {
        $opening=DB::table('lines as l')->join('entries as e','e.id','=','l.entry_id')->join('accounts as a','a.id','=','l.account_id')
            ->where('l.case_id',$case->id)->where('e.status','published')->whereIn('a.code',['1101','1102'])
            ->whereDate('e.posted_on','<',$period->starts_on)->selectRaw('COALESCE(SUM(l.debit-l.credit),0) AS opening')->value('opening');
        return bcadd((string)$opening,'0',2);
    }
}

