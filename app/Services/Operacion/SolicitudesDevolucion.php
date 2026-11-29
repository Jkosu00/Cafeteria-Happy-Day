<?php

namespace App\Services\Operacion;

use App\Models\CaseFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class SolicitudesDevolucion
{
    public function request(CaseFile $case, int $actor, int $sale, array $data): void
    {
        DB::transaction(function () use ($case,$actor,$sale,$data) {
            CaseFile::query()->lockForUpdate()->findOrFail($case->id);
            $record = DB::table('pos_sales')->where('case_id',$case->id)->where('user_id',$actor)->find($sale);
            abort_unless($record, 404);
            $line = DB::table('pos_sale_lines')->where('sale_id',$sale)->find($data['line']);
            abort_unless($line, 404);
            $requests = DB::table('pos_refund_requests')->where('case_id',$case->id);
            $prior = (clone $requests)->where('request_key', $data['key'])->first();
            if ($prior) {
                if ($prior->user_id !== $actor || $prior->sale_line_id !== $line->id
                    || bccomp((string) $prior->quantity, (string) $data['quantity'], 4) !== 0
                    || $prior->method !== $data['method'] || $prior->disposition !== $data['disposition']
                    || $prior->reason !== $data['reason']) {
                    throw ValidationException::withMessages([
                        'key' => 'La clave ya corresponde a otra solicitud de devolución. Consulta la solicitud registrada.',
                    ]);
                }
                return;
            }
            $returned = DB::table('pos_returns')->where('sale_line_id',$line->id)->sum('quantity');
            $pending = (clone $requests)->where('sale_line_id',$line->id)->where('status','pending')->sum('quantity');
            if (bccomp(bcadd(bcadd((string)$pending,(string)$returned,4),$data['quantity'],4),$line->quantity,4) > 0) {
                throw ValidationException::withMessages(['quantity'=>'La cantidad supera las unidades disponibles para devolver.']);
            }
            DB::table('pos_refund_requests')->insert(['case_id'=>$case->id,'sale_id'=>$sale,'sale_line_id'=>$line->id,'user_id'=>$actor,
                'request_key'=>$data['key'],'quantity'=>$data['quantity'],'method'=>$data['method'],'disposition'=>$data['disposition'],
                'reason'=>$data['reason'],'created_at'=>now(),'updated_at'=>now()]);
        },3);
    }

    public function review(CaseFile $case, int $actor, int $id, array $data, DevolverVenta $refund): void
    {
        DB::transaction(function () use ($case,$actor,$id,$data,$refund) {
            CaseFile::query()->lockForUpdate()->findOrFail($case->id);
            $requests = DB::table('pos_refund_requests')->where('case_id',$case->id);
            $request = (clone $requests)->find($id);
            abort_unless($request, 404);
            abort_if($request->user_id === $actor, 403, 'Otra persona debe revisar la solicitud.');
            if ($request->status !== 'pending') {
                if ($request->status !== $data['decision'] || $request->decision_note !== $data['reason']) {
                    throw ValidationException::withMessages([
                        'decision' => 'La solicitud ya fue revisada. Consulta la decisión guardada.',
                    ]);
                }
                return;
            }
            if ($data['decision'] === 'approved') {
                $shift = DB::table('pos_shifts')->where('case_id',$case->id)->where('status','open')
                    ->where('user_id',$request->user_id)->where('business_on',today()->toDateString())->value('id');
                abort_unless($shift, 409, 'Pide a Caja que abra un turno de hoy antes de efectuar el reembolso.');
                $refund->execute($case,$actor,$request->sale_id,[
                    'key'=>$request->request_key,'line'=>$request->sale_line_id,'quantity'=>$request->quantity,'method'=>$request->method,
                    'disposition'=>$request->disposition,'reason'=>$data['reason'],'shift'=>$shift,
                ], $request->user_id);
            }
            $requests->where('id',$id)->update(['status'=>$data['decision'],'decision_note'=>$data['reason'],
                'reviewed_by'=>$actor,'reviewed_at'=>now(),'updated_at'=>now()]);
        },3);
    }
}

