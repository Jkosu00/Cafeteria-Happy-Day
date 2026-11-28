<?php

namespace App\Services\Operacion;

use App\Models\CaseFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class FacturacionAcademica
{
    public const LEGEND='Simulación académica · sin validez fiscal';

    public function create(CaseFile $case,int $sale,string $kind,array $payload,?int $original=null): int
    {
        $mode = 'accept';
        if (! $original && $case->scope === 'demo' && \App\Support\BusinessWorkspace::technical()) {
            $settings = DB::table('operations_settings')->where('case_id', $case->id);
            $mode = $settings->value('next_simulation') ?? 'accept';
            $settings->update(['next_simulation' => 'accept', 'updated_at' => now()]);
        }
        return DB::table('academic_documents')->insertGetId([
            'case_id'=>$case->id,'sale_id'=>$sale,'original_id'=>$original,
            'identifier'=>'SIM-'.Str::uuid(),'kind'=>$kind,'mode'=>$mode,'status'=>'pending',
            'payload'=>json_encode(['notice'=>self::LEGEND,'version'=>'HD-SIM-1','environment'=>'academic']+$payload,JSON_THROW_ON_ERROR),
            'created_at'=>now(),'updated_at'=>now(),
        ]);
    }

    public function process(int $id,?int $actor=null,bool $resume=false): void
    {
        DB::transaction(function () use ($id,$actor,$resume) {
            $document=DB::table('academic_documents')->lockForUpdate()->find($id);
            if (!$document || ($document->status!=='pending' && !($resume && $document->status==='deferred'))) return;
            $status=match ($document->mode) {
                'reject'=>'rejected','delay'=>$resume ? 'accepted' : 'deferred',default=>'accepted',
            };
            $reason=match ($status) {
                'rejected'=>'El caso de práctica exige documentar una corrección académica.',
                'deferred'=>'Demora simulada. Recupera el mismo comprobante desde el historial.',
                default=>'Comprobante generado localmente',
            };
            DB::table('academic_documents')->where('id',$id)->update(['status'=>$status,'updated_at'=>now()]);
            $this->event($id,$actor,$status,$reason);
        },3);
    }

    public function correct(CaseFile $case,int $actor,int $id,string $action,string $reason,?string $receiver=null): void
    {
        DB::transaction(function () use ($case,$actor,$id,$action,$reason,$receiver) {
            CaseFile::query()->lockForUpdate()->findOrFail($case->id);
            $document=DB::table('academic_documents')->where('case_id',$case->id)->lockForUpdate()->find($id);
            abort_unless($document,404);
            if ($action==='resume') {
                $this->process($id,$actor,true);
                return;
            }
            if ($action==='invalidate') {
                abort_unless($document->status==='accepted',409);
                DB::table('academic_documents')->where('id',$id)->update(['status'=>'invalidated','updated_at'=>now()]);
                $this->event($id,$actor,'invalidated',$reason);
                return;
            }
            abort_unless($document->status==='rejected',409);
            abort_if(DB::table('academic_documents')->where('original_id',$id)->exists(),409,'Ya se registró una corrección.');
            $payload=json_decode($document->payload,true,512,JSON_THROW_ON_ERROR);
            if ($receiver) $payload['receiver']['name']=$receiver;
            if ($document->kind==='credit_fiscal' && empty($payload['receiver']['name'])) {
                throw ValidationException::withMessages(['receiver'=>'Indica un receptor ficticio.']);
            }
            $replacement=$this->create($case,$document->sale_id,$document->kind,$payload,$document->id);
            $this->event($id,$actor,'corrected',$reason);
            DB::afterCommit(fn()=> rescue(fn()=> $this->process($replacement,$actor)));
        },3);
    }

    private function event(int $id,?int $actor,string $action,string $reason): void
    {
        DB::table('academic_events')->insert(['document_id'=>$id,'user_id'=>$actor,'action'=>$action,'reason'=>$reason,'created_at'=>now()]);
    }
}
