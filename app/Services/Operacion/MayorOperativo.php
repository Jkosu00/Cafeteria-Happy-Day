<?php

namespace App\Services\Operacion;

use App\Models\CaseFile;
use App\Models\DailyOperation;
use App\Models\Entry;
use App\Models\Period;
use App\Services\Contabilidad\PublicarAsiento;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class MayorOperativo
{
    public const TENDER_ACCOUNTS = ['cash'=>'1101','transfer'=>'1102','card'=>'1109','credit'=>'1103'];

    public function __construct(private PublicarAsiento $publisher) {}

    public function period(CaseFile $case, string $date): Period
    {
        $period = $case->periods()->whereDate('starts_on','<=',$date)->whereDate('ends_on','>=',$date)->lockForUpdate()->first();
        if (!$period || $period->status !== 'open') {
            throw ValidationException::withMessages(['period'=>'Abre el periodo contable de la fecha de operación.']);
        }
        return $period;
    }

    public function post(CaseFile $case, int $actor, string $date, string $reference, string $label, string $kind,
        array $debits, array $credits, string $source, ?array $credit = null, ?int $evidence = null): Entry
    {
        $period=$this->period($case,$date);
        $debits=array_filter($debits);
        $credits=array_filter($credits);
        $codes=array_unique([...array_keys($debits), ...array_keys($credits)]);
        $accounts=$case->accounts()->whereIn('code',$codes)->where('active',true)->pluck('id','code');
        if (count($accounts)!==count($codes)) {
            throw ValidationException::withMessages(['asiento'=>'Falta una cuenta activa para registrar esta operación.']);
        }
        $movement=$case->movements()->create([
            'period_id'=>$period->id,'reference'=>$reference,'description'=>$label,'type'=>$kind,
            'occurred_on'=>$date,'accrued_on'=>$date,'paid_on'=>$credit ? null : $date,
            'evidence_id'=>$evidence,'amount'=>Dinero::decimal(array_sum($debits)),
        ]);
        DB::table('operational_sources')->insert([
            'case_id'=>$case->id,'movement_id'=>$movement->id,'source'=>$source,'reference'=>$reference,
        ]);
        if ($credit) {
            DailyOperation::create([
                'case_id'=>$case->id,'movement_id'=>$movement->id,'submission_key'=>(string) Str::uuid(),
                'kind'=>$kind,'payment_mode'=>'credit','party'=>$credit['party'],
                'due_on'=>$credit['due_on'],'amount'=>Dinero::decimal($credit['amount']),
            ]);
        }
        $entry=$case->entries()->create([
            'period_id'=>$period->id,'movement_id'=>$movement->id,'user_id'=>$actor,
            'kind'=>'regular','status'=>'draft','version'=>1,'posted_on'=>$date,'description'=>$label,
        ]);
        foreach ($debits as $code=>$amount) {
            $entry->lines()->create(['case_id'=>$case->id,'account_id'=>$accounts[$code],'debit'=>Dinero::decimal($amount),'credit'=>'0.00']);
        }
        foreach ($credits as $code=>$amount) {
            $entry->lines()->create(['case_id'=>$case->id,'account_id'=>$accounts[$code],'debit'=>'0.00','credit'=>Dinero::decimal($amount)]);
        }

        return $this->publisher->publishLocked($case,$period,$entry,1,$actor);
    }
}
