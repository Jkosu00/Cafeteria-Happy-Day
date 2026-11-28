<?php

namespace Database\Seeders;

use App\Models\CaseFile;
use App\Models\PeriodCost;
use App\Models\User;
use App\Services\Contabilidad\CerrarPeriodo;
use App\Services\Contabilidad\Libro;
use App\Services\Contabilidad\PublicarAsiento;
use App\Services\Contabilidad\RegistroDiario;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Ramsey\Uuid\Uuid;

class DemoOperativoSeeder extends Seeder
{
    public function run(RegistroDiario $daily,PublicarAsiento $publisher,Libro $book,CerrarPeriodo $closing): void
    {
        if (! \App\Support\BusinessWorkspace::technical()) {
            throw new \RuntimeException('Usa una base aislada de pruebas.');
        }
        DB::transaction(function() use($daily,$publisher,$book,$closing){
            $case=CaseFile::where('scope','demo')->lockForUpdate()->firstOrFail();
            $actor=User::where('email',config('happyday.demo_email'))->firstOrFail()->id;
            $period=$case->periods()->firstOrCreate(['starts_on'=>'2026-10-01'],['ends_on'=>'2026-10-31'])->refresh();
            if ($period->entries()->exists() || $case->movements()->where('period_id',$period->id)->exists() || $period->status!=='open') return;
            $text="Mes operativo sintético para entrenamiento. GEM pp. 70–71 estima USD 450 de venta diaria; el dossier y el Excel muestran USD 13,500 mensuales aproximados.\nLas fechas, contrapartes, importes individuales, cobros y pagos son simulados. La base inicial proviene del control académico y no representa caja verificada.\n";
            $hash=hash('sha256',$text);
            $path="evidence/{$case->id}/demo-operativo-$hash.txt";
            Storage::disk('local')->put($path,$text);
            $file=$case->evidence()->firstOrCreate(['sha256'=>$hash],[
                'user_id'=>$actor,'title'=>'Reconstrucción operativa de demostración','kind'=>'book','origin'=>'GEM pp. 70–73 y dossier académico',
                'locator'=>'Supuestos y detalle sintético de octubre','document_date'=>'2026-10-31','path'=>$path,'mime'=>'text/plain','restricted'=>true,
            ]);
            $record=function(string $tag,array $values) use($case,$actor,$file,$daily,$publisher){
                $entry=$daily->create($case,$values+[
                    'submission_key'=>Uuid::uuid5(Uuid::NAMESPACE_URL,"https://happyday.local/demo-operativo/$tag")->toString(),
                    'payment_mode'=>'cash','party'=>'Mostrador de demostración',
                ],$actor,$file->id);
                return $publisher->execute($case,$entry->id,1,$actor);
            };
            $creditSale=$record('venta-credito',[
                'kind'=>'sale','date'=>'2026-10-12','party'=>'Cliente de práctica','description'=>'Venta facturada de demostración',
                'amount'=>'300.00','payment_mode'=>'credit','due_on'=>'2026-11-12',
            ]);
            $weights=array_map(fn($i)=>[380,415,475,495,460,520,405][$i%7],range(0,29));
            $scheduled=0;
            foreach ($weights as $index=>$weight) {
                $day=$index+1;
                $cents=$day===30 ? 1350000-$scheduled : (int)round(1350000*$weight/array_sum($weights));
                $scheduled+=$cents;
                if ($day===12) $cents-=30000;
                $record("venta-$day",[
                    'kind'=>'sale','date'=>sprintf('2026-10-%02d',$day),'description'=>'Ventas de mostrador · jornada simulada','amount'=>number_format($cents/100,2,'.',''),
                ]);
            }
            $bill=$record('compra-credito',[
                'kind'=>'purchase','date'=>'2026-10-05','party'=>'Proveedor de práctica A','description'=>'Insumos a crédito · ejemplo de dos pagos',
                'amount'=>'100.00','payment_mode'=>'credit','due_on'=>'2026-10-28',
            ]);
            foreach ([['40.00','2026-10-14','Primer abono'],['60.00','2026-10-24','Segundo abono']] as [$amount,$date,$label]) {
                $record($label,['kind'=>'pay','date'=>$date,'description'=>$label,'amount'=>$amount,'original_id'=>$bill->movement->dailyOperation->id]);
            }
            $open=$record('compra-pendiente',[
                'kind'=>'purchase','date'=>'2026-10-24','party'=>'Proveedor de práctica B','description'=>'Compra pendiente de liquidación',
                'amount'=>'580.00','payment_mode'=>'credit','due_on'=>'2026-11-18',
            ]);
            $record('abono-pendiente',['kind'=>'pay','date'=>'2026-10-29','description'=>'Abono a proveedor B','amount'=>'200.00','original_id'=>$open->movement->dailyOperation->id]);
            $record('cobro-parcial',['kind'=>'collect','date'=>'2026-10-23','description'=>'Cobro parcial a cliente','amount'=>'120.00','original_id'=>$creditSale->movement->dailyOperation->id]);
            foreach ([
                ['compra-contado','purchase','2026-10-09','Proveedor de práctica C','Compra de contado','6470.00'],
                ['gasto-servicios','expense','2026-10-16','Servicios de práctica','Servicios y gastos generales','2000.00'],
                ['gasto-personal','expense','2026-10-26','Nómina simulada','Remuneraciones del mes','3690.00'],
            ] as [$tag,$kind,$date,$party,$description,$amount]) {
                $record($tag,compact('kind','date','party','description','amount'));
            }
            $catalog=$case->accounts()->pluck('id','code');
            $entry=$case->entries()->create([
                'period_id'=>$period->id,'user_id'=>$actor,'kind'=>'adjustment','posted_on'=>'2026-10-31','description'=>'Consumo mensual de insumos · supuesto académico',
            ]);
            $entry->lines()->createMany([
                ['case_id'=>$case->id,'account_id'=>$catalog['5101'],'debit'=>'7150','credit'=>'0'],
                ['case_id'=>$case->id,'account_id'=>$catalog['1104'],'debit'=>'0','credit'=>'7150'],
            ]);
            $publisher->execute($case,$entry->id,1,$actor);
            foreach (['1101','1104'] as $account) {
                $balance=$book->mayor($case,$period,$catalog[$account])['balance'];
                $period->reconciliations()->create(['case_id'=>$case->id,'account_id'=>$catalog[$account],'user_id'=>$actor,
                    'evidence_id'=>$file->id,'observed'=>$balance,'note'=>'Conciliación simulada del mes operativo.']);
            }
            PeriodCost::firstOrCreate(['case_id'=>$case->id,'period_id'=>$period->id],[
                'user_id'=>$actor,'evidence_id'=>$file->id,'method'=>'process','nature'=>'estimated','origin'=>'Dossier académico y volumen sintético de práctica',
                'note'=>'Materiales, trabajo e indirectos corresponden a un subconjunto atribuible simulado.',
                'inputs'=>['material_method'=>'direct','material'=>1750,'labor'=>540,'overhead'=>285,'wip'=>'no','portions'=>1500],
            ]);
            $closing->execute($case,$period->id,'review',$actor,$period->revision,null);
            $closing->execute($case,$period->id,'close',$actor,$period->revision,null);
        });
    }
}

