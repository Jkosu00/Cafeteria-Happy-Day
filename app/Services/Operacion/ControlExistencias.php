<?php

namespace App\Services\Operacion;

use App\Models\CaseFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ControlExistencias
{
    public function __construct(private Kardex $stock,private MayorOperativo $book) {}

    public function start(CaseFile $case,int $actor,array $data): int
    {
        $key = $data['preparation_key'] ?? (string) Str::uuid();
        $fingerprint = HuellaSolicitud::calcular($data);
        return DB::transaction(function() use($case,$actor,$data,$key,$fingerprint){
            CaseFile::query()->lockForUpdate()->findOrFail($case->id);
            $prior = DB::table('stock_preparations')->where('case_id', $case->id)
                ->where('request_key', $key)->first();
            if ($prior) {
                abort_unless($prior->user_id === $actor, 404);
                HuellaSolicitud::comprobar($prior->request_fingerprint, $fingerprint, 'preparation_key');
                return $prior->id;
            }
            $output=$this->stock->item($case,$data['output']);
            $this->stock->location($case,$data['location']);
            abort_unless($output->active && $output->policy==='tracked',409,'El producto terminado debe tener existencia controlada.');
            $recipeId = $data['recipe_id'] ?? null;
            if ($recipeId) {
                abort_unless(DB::table('recipes')->where('case_id',$case->id)->where('output_item_id',$output->id)->where('id',$recipeId)->exists(),422,'La receta corresponde a otro producto.');
            }
            if (isset($data['expected_yield'])) {
                abort_if($recipeId || $output->components,422,'Selecciona una versión existente o define una receta de tanda para un producto terminado.');
                $ingredients = [];
                foreach ($data['ingredients'] as $row) {
                    $part = $this->stock->item($case,$row['item']);
                    abort_if($part->id === $output->id || !$part->active || $part->policy !== 'tracked',422,'Revisa los ingredientes de la receta.');
                    $ingredients[$part->id] ??= ['item'=>$part->id,'name'=>$part->name,'unit'=>$part->unit,'quantity'=>'0'];
                    $ingredients[$part->id]['quantity'] = bcadd($ingredients[$part->id]['quantity'],$row['quantity'],4);
                }
                $name = $output->name.' · '.$output->sku;
                $version = 1 + (int)DB::table('recipes')->where('case_id',$case->id)->where('name',$name)->max('version');
                $recipeId = DB::table('recipes')->insertGetId(['case_id'=>$case->id,'name'=>$name,'version'=>$version,
                    'output_item_id'=>$output->id,'expected_yield'=>$data['expected_yield'],
                    'ingredients'=>json_encode(array_values($ingredients),JSON_THROW_ON_ERROR),'created_at'=>now(),'updated_at'=>now()]);
            }
            $date=today()->toDateString();
            $id=DB::table('stock_preparations')->insertGetId([
                'case_id'=>$case->id,'item_id'=>$output->id,'location_id'=>$data['location'],'user_id'=>$actor,'status'=>'preparing',
                'label'=>$data['label'],'recipe_id'=>$recipeId,'request_key'=>$key,'request_fingerprint'=>$fingerprint,'created_at'=>now(),'updated_at'=>now(),
            ]);
            $sources=[];
            foreach($data['ingredients'] as $ingredient){
                $source=isset($ingredient['lot']) ? $this->stock->lot($case,$ingredient['lot']) : null;
                $sources=[...$sources,...$this->stock->take($case,$actor,$ingredient['item'],$ingredient['quantity'],$date,'preparation',
                    'TANDA-'.$id,null,$source?->id)];
            }
            $cost=array_sum(array_column($sources,'cost'));
            DB::table('stock_preparations')->where('id',$id)->update(['material_cost'=>$cost,'sources'=>json_encode($sources,JSON_THROW_ON_ERROR)]);
            if($cost) $this->book->post($case,$actor,$date,'TANDA-'.$id.'-MP','Insumos retirados para '.$data['label'],'other',
                ['1105'=>$cost],['1104'=>$cost],'preparation');
            return $id;
        },3);
    }

    public function finish(CaseFile $case,int $actor,int $id,array $data): void
    {
        DB::transaction(function() use($case,$actor,$id,$data){
            CaseFile::query()->lockForUpdate()->findOrFail($case->id);
            $batch=DB::table('stock_preparations')->where('case_id',$case->id)->lockForUpdate()->find($id);
            abort_unless($batch,404);
            $portions = bcadd((string) $data['portions'], '0', 4);
            $conversion = isset($data['conversion']) ? Dinero::cents($data['conversion']) : null;
            $fingerprint = HuellaSolicitud::calcular([
                'portions' => $portions,
                'conversion' => $conversion,
                'expires_on' => $data['expires_on'] ?? null,
            ]);
            if ($batch->yield_fingerprint !== null) {
                HuellaSolicitud::comprobar($batch->yield_fingerprint, $fingerprint, 'portions');
                return;
            }
            abort_unless(in_array($batch->status,['preparing','yield_pending'],true),409);
            if(bccomp($portions,'0',4)===0){
                DB::table('stock_preparations')->where('id',$id)->update(['status'=>'yield_pending','portions'=>$portions,'updated_at'=>now()]);
                return;
            }
            $sources=array_column(json_decode($batch->sources,true,512,JSON_THROW_ON_ERROR),'lot');
            if(DB::table('stock_lots')->whereIn('id',$sources)->whereNotNull('blocked_at')->exists()){
                throw ValidationException::withMessages(['portions'=>'Hay una partida de origen inmovilizada. Revisa la tanda.']);
            }
            $cost=$batch->material_cost+($conversion ?? 0);
            $date=today()->toDateString();
            $this->stock->receive($case,$actor,$batch->item_id,$batch->location_id,$portions,$cost,$date,'production','TANDA-'.$id,
                ['preparation_id'=>$id,'expires_on'=>$data['expires_on'] ?? null]);
            if($cost) $this->book->post($case,$actor,$date,'TANDA-'.$id.'-PT','Producción disponible '.$batch->label,'other',
                ['1104'=>$cost],['1105'=>$batch->material_cost,'5103'=>$conversion ?? 0],'production');
            DB::table('stock_preparations')->where('id',$id)->update([
                'status'=>'ready','portions'=>$portions,'conversion_cost'=>$conversion,
                'yield_fingerprint'=>$fingerprint,'updated_at'=>now(),
            ]);
        },3);
    }

    public function closePreparation(CaseFile $case,int $actor,int $id,array $data): void
    {
        DB::transaction(function() use($case,$actor,$id,$data){
            CaseFile::query()->lockForUpdate()->findOrFail($case->id);
            $batch=DB::table('stock_preparations')->where('case_id',$case->id)->lockForUpdate()->find($id);
            abort_unless($batch,404);
            abort_unless($batch->status==='ready',409);
            $lots=DB::table('stock_lots')->where('preparation_id',$id)->where('quantity','>',0)
                ->orderByRaw('expires_on NULLS LAST')->orderBy('received_on')->orderBy('id')->lockForUpdate()->get();
            $date=today()->toDateString();
            $unfit = '0';
            $balance = '0';
            foreach ($lots as $lot) {
                $balance = bcadd($balance, $lot->quantity, 4);
                if (!$this->stock->fitOn($lot, $date)) $unfit = bcadd($unfit, $lot->quantity, 4);
            }
            $disposal=$data['disposal'] ?? '0';
            if(bccomp(bcadd($data['counted'],$disposal,4),$balance,4)!==0){
                throw ValidationException::withMessages(['counted'=>'El saldo contado más la disposición debe coincidir con el saldo trazado. Registra diferencias como conteo.']);
            }
            if (bccomp($unfit, '0', 4) > 0
                && ($data['destination'] !== 'waste' || bccomp($disposal, $unfit, 4) < 0)) {
                throw ValidationException::withMessages(['disposal'=>'Registra como merma al menos '.$unfit.' porciones de partidas no aptas para cerrar la tanda.']);
            }
            $lots = $lots->sortBy(fn ($lot) => $this->stock->fitOn($lot, $date));
            $reference='CIERRE-TANDA-'.$id;
            $remaining=$disposal;
            $value=0;
            foreach($lots as $lot){
                if(bccomp($remaining,'0',4)===0) break;
                $quantity=bccomp($remaining,$lot->quantity,4)>0 ? $lot->quantity : $remaining;
                $value+=$this->stock->remove($case,$actor,$lot,$quantity,$date,$data['destination'],$reference,$data['reason']);
                $remaining=bcsub($remaining,$quantity,4);
            }
            if ($data['destination'] === 'waste') DB::table('stock_moves')->where('case_id',$case->id)->where('reference',$reference)->update(['loss_stage'=>$data['stage'] ?? null]);
            if($value) $this->book->post($case,$actor,$date,$reference,'Disposición al cerrar la tanda','other',
                [$data['destination']==='waste' ? '5106':'5104'=>$value],['1104'=>$value],'production_close');
            $moves=DB::table('stock_moves')->whereIn('lot_id',DB::table('stock_lots')->where('preparation_id',$id)->select('id'));
            $sales=-(float)(clone $moves)->where('kind','sale')->sum('quantity');
            $waste=-(float)(clone $moves)->whereIn('kind',['waste','count_loss'])->sum('quantity');
            $returned=(float)(clone $moves)->where('kind','sale_return')->sum('quantity');
            $closure=['sold'=>$sales,'loss'=>$waste,'returned'=>$returned,'counted'=>$data['counted'],'disposition'=>$disposal,
                'destination'=>$data['destination'],'reason'=>$data['reason'],'actor'=>$actor,'on'=>$date];
            DB::table('stock_preparations')->where('id',$id)->update([
                'status'=>'closed','closing'=>json_encode($closure,JSON_THROW_ON_ERROR),'updated_at'=>now(),
            ]);
        },3);
    }

    public function count(CaseFile $case,int $actor,int $lotId,array $data): int
    {
        return DB::transaction(function() use($case,$actor,$lotId,$data){
            CaseFile::query()->lockForUpdate()->findOrFail($case->id);
            $lot=$this->stock->lot($case,$lotId);
            $version=DB::table('stock_moves')->where('lot_id',$lotId)->max('id');
            return DB::table('stock_counts')->insertGetId(['case_id'=>$case->id,'lot_id'=>$lotId,'user_id'=>$actor,
                'counted'=>$data['quantity'],'expected'=>$lot->quantity,'version_move'=>$version,'reason'=>$data['reason'],
                'status'=>'pending','created_at'=>now(),'updated_at'=>now()]);
        },3);
    }

    public function approveCount(CaseFile $case,int $actor,int $id): bool
    {
        return DB::transaction(function() use($case,$actor,$id){
            CaseFile::query()->lockForUpdate()->findOrFail($case->id);
            $count=DB::table('stock_counts')->where('case_id',$case->id)->lockForUpdate()->find($id);
            abort_unless($count,404);
            if ($count->status === 'approved') return true;
            if ($count->status === 'stale') return false;
            abort_unless($count->status==='pending',409);
            $lot=$this->stock->lot($case,$count->lot_id);
            $last=DB::table('stock_moves')->where('lot_id',$lot->id)->max('id');
            if ((int) $last !== (int) $count->version_move) {
                DB::table('stock_counts')->where('id', $id)->update(['status'=>'stale','updated_at'=>now()]);
                return false;
            }
            if(bccomp($count->counted,$lot->quantity,4)>0) {
                throw ValidationException::withMessages(['count'=>'El sobrante requiere una entrada respaldada con su origen y costo.']);
            }
            $missing=bcsub($lot->quantity,$count->counted,4);
            if(bccomp($missing,'0',4)>0) {
                $date=today()->toDateString();
                $reference='CONTEO-'.$id;
                $value=$this->stock->remove($case,$actor,$lot,$missing,$date,'count_loss',$reference,$count->reason);
                if($value) $this->book->post($case,$actor,$date,$reference,'Ajuste por faltante de inventario','other',
                    ['5106'=>$value],['1104'=>$value],'count');
            }
            DB::table('stock_counts')->where('id',$id)->update(['status'=>'approved','approved_by'=>$actor,'updated_at'=>now()]);
            return true;
        },3);
    }

    public function move(CaseFile $case,int $actor,int $lotId,array $data): void
    {
        DB::transaction(function() use($case,$actor,$lotId,$data){
            CaseFile::query()->lockForUpdate()->findOrFail($case->id);
            $lot=$this->stock->lot($case,$lotId);
            $date=today()->toDateString();
            $reference='STK-'.$data['key'];
            $transfer=$data['action']==='transfer';
            $kind=$transfer ? 'transfer_out' : 'waste';
            $fingerprint = HuellaSolicitud::calcular($data);
            $moves = DB::table('stock_moves')->where('case_id', $case->id)->where('reference', $reference);
            $prior = (clone $moves)->whereIn('kind', ['transfer_out', 'waste'])->first();
            if ($prior) {
                if ($prior->lot_id !== $lotId || $prior->user_id !== $actor || $prior->kind !== $kind) {
                    throw ValidationException::withMessages(['key'=>'La clave ya corresponde a otro movimiento de inventario.']);
                }
                HuellaSolicitud::comprobar($prior->request_fingerprint, $fingerprint);
                return;
            }
            if($transfer){
                $this->stock->location($case,$data['location']);
                abort_if((int)$data['location']===$lot->location_id,409,'Elige otra ubicación.');
            }
            $cost=$this->stock->remove($case,$actor,$lot,$data['quantity'],$date,$kind,$reference,$data['reason']);
            (clone $moves)->where('lot_id', $lotId)->where('kind', $kind)
                ->update(['request_fingerprint'=>$fingerprint]);
            if($transfer){
                $this->stock->receive($case,$actor,$lot->item_id,$data['location'],$data['quantity'],$cost,$date,'transfer_in',$reference,[
                    'commission_bps'=>$lot->commission_bps,'origin_id'=>$lotId,'supplier_id'=>$lot->supplier_id,'receipt_id'=>$lot->receipt_id,'preparation_id'=>$lot->preparation_id,
                    'external_lot'=>$lot->external_lot,'expires_on'=>$lot->expires_on,'ownership'=>$lot->ownership,'blocked_at'=>$lot->blocked_at,
                ]);
            } else {
                DB::table('stock_moves')->where('case_id',$case->id)->where('reference',$reference)->update(['loss_stage'=>$data['stage'] ?? null]);
                if ($cost) $this->book->post($case,$actor,$date,$reference,'Merma de inventario','other',['5106'=>$cost],['1104'=>$cost],'waste');
            }
        },3);
    }
}
