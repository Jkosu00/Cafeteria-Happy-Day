<?php

namespace App\Services\Contabilidad;

use App\Models\CaseFile;
use App\Models\Line;
use App\Models\Period;

class Libro
{
    public function totales(array $lines): array
    {
        $debit = $credit = '0.00';
        foreach ($lines as $line) {
            $debit = bcadd($debit, (string) (($line['debit'] ?? null) ?: '0'), 2);
            $credit = bcadd($credit, (string) (($line['credit'] ?? null) ?: '0'), 2);
        }

        return ['debit' => $debit, 'credit' => $credit, 'difference' => bcsub($debit, $credit, 2)];
    }

    public function mayor(CaseFile $case, Period $period, int $account): array
    {
        $base = Line::query()->where('lines.case_id', $case->id)->where('account_id', $account);
        $previous = (clone $base)->whereHas('entry', fn ($q) => $q->where('status', 'published')->whereDate('posted_on', '<', $period->starts_on));
        if ($case->accounts()->whereKey($account)->whereIn('group', ['income', 'expense'])->exists()) {
            $previous->whereRaw('1=0');
        }
        $opening = bcsub((string) (clone $previous)->sum('debit'), (string) $previous->sum('credit'), 2);
        $current = $base->whereHas('entry', fn ($q) => $q->where('status', 'published')->where('period_id', $period->id))
            ->with('entry.lines.account', 'entry.movement.evidence')
            ->join('entries', 'entries.id', '=', 'lines.entry_id')->select('lines.*')
            ->orderBy('entries.posted_on')->orderBy('entries.number')->orderBy('lines.id')->get();
        $balance = $opening;
        $rows = $current->map(function ($line) use (&$balance) {
            $balance = bcadd($balance, bcsub($line->debit, $line->credit, 2), 2);

            return ['line' => $line, 'balance' => $balance];
        });

        return compact('opening', 'rows', 'balance') + $this->totales($current->toArray());
    }

    public function accountActivity(CaseFile $case, array $periods)
    {
        return Line::query()->join('entries as e','e.id','=','lines.entry_id')
            ->join('accounts as a','a.id','=','lines.account_id')->where('lines.case_id',$case->id)
            ->where('e.status','published')->whereIn('e.period_id',$periods)
            ->groupBy('e.period_id','a.code','a.group')
            ->selectRaw("e.period_id, a.code, a.group, SUM((debit-credit)*100) as net,
                SUM(CASE WHEN e.kind='opening' THEN 0 ELSE (debit-credit)*100 END) as movement")
            ->toBase()->get()->groupBy('period_id');
    }

    public function worksheet(CaseFile $case, Period $period): array
    {
        $accounts = $case->accounts()->orderBy('code')->get();
        $raw = Line::query()->join('entries', 'entries.id', '=', 'lines.entry_id')
            ->where('lines.case_id', $case->id)->where('entries.status', 'published')
            ->where(function ($q) use ($period) {
                $q->where('entries.period_id', $period->id)
                    ->orWhere(fn ($q) => $q->whereDate('entries.posted_on', '<', $period->starts_on));
            })->selectRaw(
                "account_id, SUM(CASE WHEN entries.period_id = ? AND entries.kind IN ('adjustment','reversal') THEN debit-credit ELSE 0 END) AS changes, ".
                "SUM(CASE WHEN entries.period_id = ? AND entries.kind IN ('adjustment','reversal') THEN 0 ELSE debit-credit END) AS base, ".
                'SUM(CASE WHEN entries.period_id <> ? THEN debit-credit ELSE 0 END) AS previous',
                [$period->id, $period->id, $period->id]
            )->groupBy('account_id')->get()->keyBy('account_id');
        $pastResult = $result = $assets = $liabilities = $capital = $income = $expenses = '0.00';
        $rows = $accounts->map(function ($account) use ($raw, &$result, &$assets, &$liabilities, &$capital, &$income, &$expenses, &$pastResult) {
            $record = $raw->get($account->id);
            $base = (string) ($record->base ?? '0.00');
            $changes = (string) ($record->changes ?? '0.00');
            $bucket = in_array($account->group, ['income', 'expense'], true) ? 'results' : 'position';
            if ($bucket === 'results') {
                $previous = (string) ($record->previous ?? '0.00');
                $pastResult = bcsub($pastResult, $previous, 2);
                $base = bcsub($base, $previous, 2);
            }
            $adjusted = bcadd($base, $changes, 2);
            match ($account->group) {
                'asset' => $assets = bcadd($assets, $adjusted, 2),
                'liability' => $liabilities = bcsub($liabilities, $adjusted, 2),
                'equity' => $capital = bcsub($capital, $adjusted, 2),
                'income' => $income = bcsub($income, $adjusted, 2),
                'expense' => $expenses = bcadd($expenses, $adjusted, 2),
            };
            if ($bucket === 'results') {
                $result = bcsub($result, $adjusted, 2);
            }

            return compact('account', 'base', 'changes', 'adjusted', 'bucket');
        });
        $equity = bcadd(bcadd($capital, $pastResult, 2), $result, 2);
        $difference = bcsub($assets, bcadd($liabilities, $equity, 2), 2);

        $statement=$this->workColumns($rows,$pastResult,$result);
        $cash=$this->cashFlow($case,$period);
        $reports=[
            'Estado de resultados'=>['Ventas e ingresos'=>$income,'Costos y gastos'=>$expenses,'Resultado'=>$result],
            'Situación financiera'=>['Activo'=>$assets,'Pasivo'=>$liabilities,'Patrimonio final'=>$equity,'Diferencia de balance'=>$difference],
            'Cambios en el patrimonio'=>['Capital y movimientos acumulados'=>$capital,'Resultados de periodos anteriores'=>$pastResult,'Resultado del periodo'=>$result,'Patrimonio final'=>$equity],
            'Flujo de efectivo'=>['Efectivo inicial'=>$cash['opening'],'Operación'=>$cash['operation'],'Inversión'=>$cash['investment'],'Financiación'=>$cash['finance'],'Clasificación por revisar'=>$cash['unclassified'],'Efectivo final'=>$cash['closing']],
        ];
        return compact('rows','result','assets','liabilities','capital','equity','difference','income','expenses','pastResult','statement','reports','cash');
    }

    private function workColumns($rows,string $pastResult,string $result): array
    {
        $pair=fn($value)=>bccomp((string)$value,'0',2)>=0
            ? [bcadd((string)$value,'0',2),'0.00'] : ['0.00',bcsub('0',(string)$value,2)];
        $display=$rows->map(fn($row)=>[
            'account_id'=>$row['account']->id,'label'=>$row['account']->label(),
            'values'=>[...$pair($row['base']),...$pair($row['changes']),...$pair($row['adjusted']),
                ...$pair($row['bucket']==='results' ? $row['adjusted'] : '0'),...$pair($row['bucket']==='position' ? $row['adjusted'] : '0')],
        ])->all();
        $zeros=array_fill(0,6,'0.00');
        if (bccomp($pastResult,'0',2)!==0) {
            $previous=$pair(bcsub('0',$pastResult,2));
            $display[]=['account_id'=>null,'label'=>'Resultados de periodos anteriores',
                'values'=>[...$previous,'0.00','0.00',...$previous,'0.00','0.00',...$previous]];
        }
        $display[]=['account_id'=>null,'label'=>'Resultado trasladado','values'=>[...$zeros,...$pair($result),...$pair(bcsub('0',$result,2))]];
        $totals=array_fill(0,10,'0.00');
        foreach ($display as $row) foreach ($row['values'] as $i=>$value) $totals[$i]=bcadd($totals[$i],$value,2);
        return ['rows'=>$display,'totals'=>$totals];
    }

    public function cashFlow(CaseFile $case, Period $period): array
    {
        $balances = array_fill_keys(['opening', 'operation', 'investment', 'finance', 'unclassified', 'closing'], '0.00');
        $accounts = $case->accounts()->whereIn('code', ['1101', '1102'])->pluck('id')->all();
        foreach ($accounts as $id) {
            $ledger = $this->mayor($case, $period, $id);
            $balances['opening'] = bcadd($balances['opening'], $ledger['opening'], 2);
            $balances['closing'] = bcadd($balances['closing'], $ledger['balance'], 2);
            foreach ($ledger['rows'] as ['line' => $line]) {
                $entry = $line->entry;
                $groups = $entry->lines->whereNotIn('account_id', $accounts)
                    ->map(fn ($other) => match (true) {
                        str_starts_with($other->account->code, '12') => 'investment',
                        $other->account->group === 'equity' || $other->account->code === '2104' => 'finance',
                        default => 'operation',
                    })->unique();
                $category = $entry->kind === 'opening' ? 'opening' : ($groups->count() === 1 ? $groups->first() : 'unclassified');
                $balances[$category] = bcadd($balances[$category],bcsub($line->debit,$line->credit,2),2);
            }
        }

        return $balances;
    }
}
