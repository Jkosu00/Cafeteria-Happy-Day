<?php

namespace App\Services\Operacion;

use App\Models\CaseFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class Caja
{
    public function open(CaseFile $case,int $actor,int $register,int $opening): int
    {
        return DB::transaction(function () use ($case,$actor,$register,$opening) {
            CaseFile::query()->lockForUpdate()->findOrFail($case->id);
            $drawer=DB::table('pos_registers')->where('case_id',$case->id)->where('active',true)->find($register);
            abort_unless($drawer,404);
            $busy=DB::table('pos_shifts')->where('case_id',$case->id)->whereIn('status',['open','review'])
                ->where(fn($q)=>$q->where('register_id',$register)->orWhere('user_id',$actor))->exists();
            abort_if($busy,409,'La caja o el cajero ya tiene un turno activo o en revisión.');
            $last=DB::table('pos_shifts')->where('register_id',$register)->where('status','closed')->latest('id')->lockForUpdate()->first();
            $closing=$last?->closing ? json_decode($last->closing,true,512,JSON_THROW_ON_ERROR) : [];
            if (isset($closing['handover']) && !isset($closing['handover']['accepted_by'])) {
                if ($closing['handover']['to']!==$actor || $closing['counted']['cash']!==$opening) {
                    throw ValidationException::withMessages(['opening'=>'El relevo requiere la cuenta de recepción y un nuevo conteo coincidente.']);
                }
                $closing['handover']['accepted_by']=$actor;
                $closing['handover']['accepted_at']=now()->toIso8601String();
                DB::table('pos_shifts')->where('id',$last->id)->update(['closing'=>json_encode($closing,JSON_THROW_ON_ERROR)]);
            }
            return DB::table('pos_shifts')->insertGetId([
                'case_id'=>$case->id,'register_id'=>$register,'user_id'=>$actor,'opening'=>$opening,
                'business_on'=>today()->toDateString(),'status'=>'open','created_at'=>now(),'updated_at'=>now(),
            ]);
        },3);
    }

    public function ownOpen(CaseFile $case,int $actor,int $id): object
    {
        $shift=DB::table('pos_shifts')->where('case_id',$case->id)->where('user_id',$actor)->lockForUpdate()->find($id);
        abort_unless($shift,404);
        abort_unless($shift->status==='open',409,'El turno dejó de estar abierto.');
        return $shift;
    }

    public function totals(object $shift): array
    {
        $tenders=DB::table('pos_tenders')->where('shift_id',$shift->id)
            ->selectRaw('method,SUM(applied) AS amount')->groupBy('method')->pluck('amount','method');
        return ['cash'=>(int)$shift->opening+(int)($tenders['cash'] ?? 0),
            'card'=>(int)($tenders['card'] ?? 0),'transfer'=>(int)($tenders['transfer'] ?? 0),
            'credit'=>(int)($tenders['credit'] ?? 0)];
    }

    public function close(CaseFile $case,int $actor,int $id,array $counted,?string $note,?int $receiver=null): void
    {
        DB::transaction(function () use ($case,$actor,$id,$counted,$note,$receiver) {
            CaseFile::query()->lockForUpdate()->findOrFail($case->id);
            $shift=$this->ownOpen($case,$actor,$id);
            $expected=$this->totals($shift);
            $difference=[];
            foreach ($counted as $method=>$value) $difference[$method]=$value-$expected[$method];
            $variance=max(array_map('abs',$difference));
            $tolerance=(int)DB::table('pos_registers')->where('id',$shift->register_id)->value('tolerance');
            if ($variance>$tolerance && !filled($note)) {
                throw ValidationException::withMessages(['note'=>'Describe lo observado en el conteo con diferencia.']);
            }
            $audit=['counted'=>$counted,'expected'=>$expected,'difference'=>$difference,'note'=>$note,'counted_at'=>now()->toIso8601String()];
            if ($receiver!==null) {
                $eligible=$receiver!==$actor && DB::table('memberships')->where('case_id',$case->id)->where('user_id',$receiver)
                    ->whereIn('role',\App\Support\BusinessWorkspace::technical() ? ['cashier','owner'] : ['cashier'])->exists();
                if (!$eligible) throw ValidationException::withMessages(['receiver'=>'Elige otra cuenta de caja autorizada para recibir el turno.']);
                $audit['handover']=['to'=>$receiver,'signed_by'=>$actor,'signed_at'=>now()->toIso8601String()];
            }
            DB::table('pos_shifts')->where('id',$id)->update([
                'status'=>$variance>$tolerance ? 'review' : 'closed','closing'=>json_encode($audit,JSON_THROW_ON_ERROR),'updated_at'=>now(),
            ]);
        },3);
    }

    public function approve(CaseFile $case,int $actor,int $id,string $reason): void
    {
        DB::transaction(function () use ($case,$actor,$id,$reason) {
            CaseFile::query()->lockForUpdate()->findOrFail($case->id);
            $shift=DB::table('pos_shifts')->where('case_id',$case->id)->lockForUpdate()->find($id);
            abort_unless($shift,404);
            abort_unless($shift->status==='review',409);
            abort_if(!\App\Support\BusinessWorkspace::technical() && $shift->user_id===$actor,403,'Otra persona debe aprobar la diferencia.');
            $audit=json_decode($shift->closing,true,512,JSON_THROW_ON_ERROR);
            $audit['approval']=['actor'=>$actor,'reason'=>$reason,'at'=>now()->toIso8601String()];
            DB::table('pos_shifts')->where('id',$id)->update([
                'status'=>'closed','closing'=>json_encode($audit,JSON_THROW_ON_ERROR),'approved_by'=>$actor,'updated_at'=>now(),
            ]);
        },3);
    }

    public function movement(CaseFile $case,int $actor,array $data,MayorOperativo $book): void
    {
        DB::transaction(function () use ($case,$actor,$data,$book) {
            CaseFile::query()->lockForUpdate()->findOrFail($case->id);
            $shift=$this->ownOpen($case,$actor,$data['shift']);
            $date=today()->toDateString();
            abort_unless($shift->business_on===$date,409,'Cierra el turno del día anterior.');
            $amount=Dinero::cents($data['amount']);
            $ref='CAJ-'.$data['key'];
            $fingerprint = HuellaSolicitud::calcular($data);
            $prior = $case->movements()->where('reference', $ref)->first();
            if ($prior) {
                $tender = DB::table('pos_tenders as tender')
                    ->join('entries as entry', 'entry.id', '=', 'tender.entry_id')
                    ->where('entry.movement_id', $prior->id)
                    ->where('tender.shift_id', $shift->id)->where('tender.user_id', $actor)
                    ->first(['tender.request_fingerprint']);
                abort_unless($tender, 409);
                HuellaSolicitud::comprobar($tender->request_fingerprint, $fingerprint);
                return;
            }
            $credit=$data['kind']==='deposit' ? '3101' : '1101';
            $debit=$data['kind']==='deposit' ? '1101' : ($data['kind']==='bank' ? '1102' : '3102');
            if ($data['kind']!=='deposit' && $this->totals($shift)['cash']<$amount) {
                throw ValidationException::withMessages(['amount'=>'El retiro supera el efectivo esperado del turno.']);
            }
            $entry=$book->post($case,$actor,$date,$ref,$data['reason'],'other',[$debit=>$amount],[$credit=>$amount],'cash_movement');
            DB::table('pos_tenders')->insert(['shift_id'=>$shift->id,'method'=>'cash','applied'=>$debit==='1101' ? $amount : -$amount,
                'reason'=>$data['reason'],'entry_id'=>$entry->id,'user_id'=>$actor,
                'request_fingerprint'=>$fingerprint,'created_at'=>now()]);
        },3);
    }
}
