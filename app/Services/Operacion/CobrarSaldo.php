<?php

namespace App\Services\Operacion;

use App\Models\CaseFile;
use App\Services\Contabilidad\PublicarAsiento;
use App\Services\Contabilidad\RegistroDiario;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

class CobrarSaldo
{
    public function __construct(private Caja $cash,private RegistroDiario $journal,private PublicarAsiento $publisher) {}

    public function documents(CaseFile $case,int $actor,bool $all): Builder
    {
        $posted = static function ($query, string $operation): void {
            $query->from('entries as posted_entry')->selectRaw('1')
                ->whereColumn('posted_entry.movement_id', $operation.'.movement_id')
                ->where('posted_entry.status', 'published')->whereNull('posted_entry.reverses_id')
                ->whereNotExists(fn ($reversal) => $reversal->from('entries as reversal')->selectRaw('1')
                    ->whereColumn('reversal.reverses_id', 'posted_entry.id'));
        };

        return $this->journal->openDocuments($case)->where('daily_operations.kind','sale')
            ->whereExists(fn ($query) => $posted($query, 'daily_operations'))
            ->where('daily_operations.amount', '>', function ($query) use ($posted) {
                $query->from('daily_operations as applied')->selectRaw('COALESCE(SUM(applied.amount), 0)')
                    ->whereColumn('applied.original_id', 'daily_operations.id')
                    ->whereExists(fn ($entry) => $posted($entry, 'applied'));
            })
            ->whereHas('movement',fn($q)=>$q->whereIn('id',function($query) use($case,$actor,$all){
                $query->from('pos_sales as s')->join('entries as e','e.id','=','s.entry_id')
                    ->where('s.case_id',$case->id)->when(!$all,fn($q)=>$q->where('s.user_id',$actor))->select('e.movement_id');
            }));
    }

    public function execute(CaseFile $case,int $actor,array $data,bool $all): void
    {
        DB::transaction(function() use($case,$actor,$data,$all){
            CaseFile::query()->lockForUpdate()->findOrFail($case->id);
            $shift=$this->cash->ownOpen($case,$actor,$data['shift']);
            $date=today()->toDateString();
            abort_unless($shift->business_on===$date,409,'Abre un turno de hoy para registrar el abono.');
            $prior=$this->journal->existing($case,$data['key']);
            $fingerprint = HuellaSolicitud::calcular($data);
            if($prior) {
                $tender = DB::table('pos_tenders')->where('entry_id', $prior->id)
                    ->where('shift_id', $shift->id)->where('user_id', $actor)->first();
                abort_unless($tender, 409);
                HuellaSolicitud::comprobar($tender->request_fingerprint, $fingerprint);
                return;
            }
            $original=$this->documents($case,$actor,$all)->findOrFail($data['original']);
            $evidence=isset($data['evidence']) ? $case->evidence()->findOrFail($data['evidence'])->id : null;
            $method=$data['method'];
            $entry=$this->journal->create($case,[
                'submission_key'=>$data['key'],'date'=>$date,'kind'=>'collect','original_id'=>$original->id,
                'description'=>'Abono de mostrador · '.$original->party,'amount'=>$data['amount'],'payment_mode'=>$method==='cash' ? 'cash' : 'bank',
            ],$actor,$evidence);
            $entry=$this->publisher->execute($case,$entry->id,1,$actor);
            DB::table('pos_tenders')->insert(['shift_id'=>$shift->id,'method'=>$method,'applied'=>Dinero::cents($data['amount']),
                'entry_id'=>$entry->id,'user_id'=>$actor,'reason'=>'Abono de cliente',
                'request_fingerprint'=>$fingerprint,'created_at'=>now()]);
        },3);
    }
}
