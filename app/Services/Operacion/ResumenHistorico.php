<?php

namespace App\Services\Operacion;

use App\Models\CaseFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ResumenHistorico
{
    public function __construct(private MayorOperativo $book) {}

    public function save(CaseFile $case,int $actor,array $data): void
    {
        DB::transaction(function() use($case,$actor,$data) {
            CaseFile::query()->lockForUpdate()->findOrFail($case->id);
            $scope=DB::table('pos_historical_summaries')->where('case_id',$case->id);
            if ((clone $scope)->where('request_key',$data['key'])->exists()) return;
            $period=$this->book->period($case,$data['end']);
            if($data['start']<$period->starts_on->toDateString()){
                throw ValidationException::withMessages(['start'=>'Divide las cifras por periodo contable.']);
            }
            if($scope->where('starts_on','<=',$data['end'])->where('ends_on','>=',$data['start'])->exists()
                || DB::table('pos_sales')->where('case_id',$case->id)->whereBetween('business_on',[$data['start'],$data['end']])->exists()
                || $case->movements()->where('type','sale')->whereBetween('occurred_on',[$data['start'],$data['end']])
                    ->whereHas('entries',fn($q)=>$q->whereIn('status',['draft','published']))->exists()) {
                throw ValidationException::withMessages(['start'=>'Ya hay ventas o un resumen en parte del intervalo. Revisa el diario.']);
            }
            $file=$case->evidence()->findOrFail($data['evidence']);
            $total=Dinero::cents($data['total']);
            $tax=Dinero::cents($data['tax']);
            if($tax >= $total) throw ValidationException::withMessages(['tax'=>'Revisa el impuesto documentado frente al total.']);
            $id=DB::table('pos_historical_summaries')->insertGetId(['case_id'=>$case->id,'user_id'=>$actor,'evidence_id'=>$file->id,
                'starts_on'=>$data['start'],'ends_on'=>$data['end'],'total'=>$total,'coverage'=>$data['coverage'],
                'request_key'=>$data['key'],'created_at'=>now()]);
            $entry=$this->book->post($case,$actor,$data['end'],'RES-HIS-'.$data['key'],'Resumen histórico de ventas','sale',
                [MayorOperativo::TENDER_ACCOUNTS[$data['method']]=>$total],['4101'=>$total-$tax,'2103'=>$tax],'historical_summary',null,$file->id);
            DB::table('pos_historical_summaries')->where('id',$id)->update(['entry_id'=>$entry->id]);
        },3);
    }
}
