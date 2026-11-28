<?php

namespace Database\Seeders;

use App\Models\CaseFile;
use App\Models\User;
use App\Services\Operacion\Kardex;
use App\Services\Operacion\MayorOperativo;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class MostradorDemoSeeder extends Seeder
{
    public function run(Kardex $stock,MayorOperativo $book): void
    {
        if (! \App\Support\BusinessWorkspace::technical()) {
            throw new \RuntimeException('Usa una base aislada de pruebas.');
        }
        DB::transaction(function() use($stock,$book){
            $case=CaseFile::where('scope','demo')->lockForUpdate()->firstOrFail();
            $actor=User::where('email',config('happyday.demo_email'))->firstOrFail();
            DB::table('memberships')->insertOrIgnore(['case_id'=>$case->id,'user_id'=>$actor->id,'role'=>'owner']);
            DB::table('pos_registers')->insertOrIgnore(['case_id'=>$case->id,'name'=>'Caja principal · práctica','tolerance'=>0]);
            foreach(['Congelador','Almacén','Mostrador'] as $name) DB::table('stock_locations')->insertOrIgnore(['case_id'=>$case->id,'name'=>$name]);
            $locations=DB::table('stock_locations')->where('case_id',$case->id)->pluck('id','name');
            $origin='Práctica sintética. Familias y logística basadas en GEM pp. 19–39 y SGA pp. 14–19. Precios, conversiones y tratamiento simulados.';
            foreach([
                'Distribuidor de bebidas de práctica'=>['delivery',1,[2,5]],
                'Despensa La Oriental · práctica'=>['delivery',1,[2,5]],
                'Lácteos San Antonio · práctica'=>['delivery',1,[3,6]],
                'Repostería Lorena · práctica'=>['delivery',1,[2,4,6]],
                'Viaje a San Miguel · práctica'=>['pickup',1,[2,5]],
            ] as $name=>[$mode,$lead,$schedule]) DB::table('stock_suppliers')->insertOrIgnore(['case_id'=>$case->id,'name'=>$name,
                'mode'=>$mode,'lead_days'=>$lead,'schedule'=>json_encode($schedule),'source'=>$origin]);
            $ids=[];
            foreach([
                'BEB'=>['Bebida fría','Bebidas','unidad','caja',24,150,'tracked',true],
                'ALM'=>['Almuerzo con pollo','Almuerzo','porción','porción',1,450,'tracked',true],
                'POS'=>['Porción de pastel','Repostería','porción','porción',1,200,'tracked',true],
                'POL'=>['Muslos crudos','Insumos','kg','bolsa',2,null,'tracked',false],
                'VER'=>['Verduras','Insumos','kg','kg',1,null,'periodic',false],
                'COMB'=>['Combo pollo con bebida','Almuerzo','combo',null,1,565,'none',true],
                'IVA-DEMO'=>['Venta de control IVA','Práctica fiscal','unidad',null,1,1130,'none',false],
            ] as $sku=>[$name,$family,$unit,$buy,$factor,$price,$policy,$favorite]){
                $components=$sku==='COMB' ? json_encode([['item'=>$ids['ALM'],'quantity'=>'1'],['item'=>$ids['BEB'],'quantity'=>'1']]) : null;
                DB::table('stock_items')->insertOrIgnore(['case_id'=>$case->id,'sku'=>$sku,'name'=>$name,'family'=>$family,
                    'unit'=>$unit,'purchase_unit'=>$buy,'pack'=>$factor,'price'=>$price,'policy'=>$policy,'tax_kind'=>'taxed',
                    'tax_bps'=>1300,'favorite'=>$favorite,'components'=>$components,'source'=>$origin,'created_at'=>now(),'updated_at'=>now()]);
                $ids[$sku]=DB::table('stock_items')->where('case_id',$case->id)->where('sku',$sku)->value('id');
            }
            $suppliers=DB::table('stock_suppliers')->where('case_id',$case->id)->pluck('id','name');
            foreach([
                ['BEB','Distribuidor de bebidas de práctica',true],['POL','Despensa La Oriental · práctica',true],
                ['POL','Lácteos San Antonio · práctica',false],['POS','Repostería Lorena · práctica',true],
                ['VER','Viaje a San Miguel · práctica',true],
            ] as [$sku,$supplier,$preferred]){
                DB::table('stock_supply_links')->insertOrIgnore(['item_id'=>$ids[$sku],'supplier_id'=>$suppliers[$supplier],'preferred'=>$preferred]);
            }
            $date=today()->toDateString();
            $period=$case->periods()->firstOrCreate(['starts_on'=>today()->startOfMonth()->toDateString()],
                ['ends_on'=>today()->endOfMonth()->toDateString()])->refresh();
            if ($period->status!=='open') return;
            foreach([
                'BEB'=>['Mostrador','48',2400],'ALM'=>['Mostrador','20',2400],'POS'=>['Mostrador','12',1440],'POL'=>['Congelador','5',1500],
            ] as $sku=>[$place,$quantity,$value]){
                $reference='MOSTRADOR-DEMO-'.$sku;
                if($case->movements()->where('reference',$reference)->exists()) continue;
                $stock->receive($case,$actor->id,$ids[$sku],$locations[$place],$quantity,$value,$date,'opening',$reference);
                $book->post($case,$actor->id,$date,$reference,'Existencia inicial sintética de mostrador','other',
                    ['1104'=>$value],['3101'=>$value],'opening');
            }
        },3);
    }
}
