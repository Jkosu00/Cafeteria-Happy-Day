<?php

namespace App\Services\Contabilidad;

use App\Models\CaseFile;
use App\Models\DailyOperation;
use App\Models\Entry;
use App\Models\Period;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class RegistroDiario
{
    public function create(CaseFile $case, array $data, int $actor, ?int $support): Entry
    {
        return DB::transaction(function () use ($case,$data,$actor,$support) {
            CaseFile::query()->lockForUpdate()->findOrFail($case->id);
            if ($record=$this->existing($case,$data['submission_key'])) return $record;

            $period=$this->openPeriod($case,$data['date']);
            $original=null;
            if (in_array($data['kind'],['pay','collect'],true)) {
                $original=$this->openDocuments($case)->lockForUpdate()->findOrFail($data['original_id']);
                $expected=$data['kind']==='pay' ? ['purchase','expense'] : ['sale'];
                abort_unless(in_array($original->kind,$expected,true) && $original->posted(),409,'Publica primero el documento original.');
                $this->assertSettlement($original,$data['amount'],$data['date']);
            }

            $description=$data['description'];
            $movement=$case->movements()->create([
                'period_id'=>$period->id,'evidence_id'=>$support,'reference'=>'DJ-'.$data['submission_key'],
                'type'=>$data['kind'],'occurred_on'=>$data['date'],'accrued_on'=>$data['date'],
                'paid_on'=>$data['payment_mode']==='credit' ? null : $data['date'],
                'description'=>$description,'amount'=>$data['amount'],
            ]);
            $operation=DailyOperation::create([
                'case_id'=>$case->id,'movement_id'=>$movement->id,'original_id'=>$original?->id,
                'submission_key'=>$data['submission_key'],'kind'=>$data['kind'],'payment_mode'=>$data['payment_mode'],
                'party'=>$original?->party ?? ($data['party'] ?? null),
                'due_on'=>$data['payment_mode']==='credit' ? ($data['due_on'] ?? null) : null,
                'amount'=>$data['amount'],
            ]);
            $entry=$case->entries()->create([
                'period_id'=>$period->id,'movement_id'=>$movement->id,'user_id'=>$actor,
                'kind'=>'regular','posted_on'=>$data['date'],'description'=>$description,
            ]);
            [$debit,$credit]=$this->codes($operation);
            $accounts=$case->accounts()->whereIn('code',[$debit,$credit])->where('active',true)->pluck('id','code');
            if ($accounts->count()!==2) throw ValidationException::withMessages(['kind'=>'Las cuentas de esta operación deben estar activas.']);
            $entry->lines()->createMany([
                ['case_id'=>$case->id,'account_id'=>$accounts[$debit],'debit'=>$operation->amount,'credit'=>'0.00'],
                ['case_id'=>$case->id,'account_id'=>$accounts[$credit],'debit'=>'0.00','credit'=>$operation->amount],
            ]);
            $case->audit($actor,'caja.borrador',$entry,['tipo'=>$operation->kind,'documento_original'=>$original?->id,'importe'=>$operation->amount]);
            return $entry;
        },3);
    }

    public function existing(CaseFile $case, string $key): ?Entry
    {
        $operation=DailyOperation::where('case_id',$case->id)->where('submission_key',$key)->first();
        return $operation?->movement?->entries()->whereNull('reverses_id')->oldest('id')->first();
    }

    public function openDocuments(CaseFile $case)
    {
        return DailyOperation::query()->where('case_id',$case->id)->whereNull('original_id')->where('payment_mode','credit')
            ->with('movement.entries.reversal','settlements.movement.entries.reversal');
    }

    public function assertPosting(Entry $entry, Collection $lines): void
    {
        $operation=$entry->movement?->dailyOperation;
        if (!$operation || $entry->reverses_id) return;
        $original=$operation->original;
        if ($original) {
            abort_unless($original->posted(),409,'Publica el documento original antes de liquidarlo.');
            $this->assertSettlement($original,$operation->amount,$entry->posted_on->toDateString());
        }
        [$debit,$credit]=$this->codes($operation);
        $debitTotal=$this->side($lines,'debit');
        $creditTotal=$this->side($lines,'credit');
        $fixed=($operation->payment_mode==='credit' || $operation->original_id) 
            && ($this->side($lines,'debit',$debit) !== $operation->amount && in_array($debit,['1103','2101'],true)
                || $this->side($lines,'credit',$credit) !== $operation->amount && in_array($credit,['1103','2101'],true));
        if ($entry->posted_on->toDateString()!==$operation->movement->occurred_on->toDateString() ||
            $debitTotal!==$operation->amount || $creditTotal!==$operation->amount || $fixed) {
            throw ValidationException::withMessages(['asiento'=>'La fecha, el importe y la cuenta por cobrar o pagar deben coincidir con el documento de caja.']);
        }
    }

    public function assertReversal(Entry $entry): void
    {
        $operation=$entry->movement?->dailyOperation;
        if (!$operation || $operation->original_id) return;
        if ($operation->settlements()->with('movement.entries.reversal')->get()->contains(fn($payment)=>$payment->posted())) {
            throw ValidationException::withMessages(['asiento'=>'Revierte primero las liquidaciones publicadas de este documento.']);
        }
    }

    private function openPeriod(CaseFile $case,string $date): Period
    {
        $period=$case->periods()->whereDate('starts_on','<=',$date)->whereDate('ends_on','>=',$date)->lockForUpdate()->first();
        if (!$period || $period->status!=='open') throw ValidationException::withMessages(['date'=>'Abre el periodo de esa fecha antes de registrar la operación.']);
        return $period;
    }

    private function assertSettlement(DailyOperation $original,string $amount,string $date): void
    {
        if ($date<$original->movement->occurred_on->toDateString() || bccomp($amount,$original->balance(),2)>0) {
            throw ValidationException::withMessages(['amount'=>'Revisa la fecha y el importe. El saldo pendiente del documento es USD '.$original->balance().'.']);
        }
    }

    private function codes(DailyOperation $operation): array
    {
        $money=$operation->payment_mode==='bank' ? '1102' : '1101';
        $asset=$operation->payment_mode==='credit' ? '1103' : $money;
        $liability=$operation->payment_mode==='credit' ? '2101' : $money;
        return match($operation->kind) {
            'sale'=>[$asset,'4101'],
            'purchase'=>['1104',$liability],
            'expense'=>['5104',$liability],
            'collect'=>[$money,'1103'],
            'pay'=>['2101',$money],
            'loan'=>[$money,'2104'],
        };
    }

    private function side(Collection $lines,string $column,?string $code=null): string
    {
        return $lines->reduce(fn($sum,$line)=>$code===null || $line->account->code===$code
            ? bcadd($sum,$line->{$column},2) : $sum,'0.00');
    }
}

