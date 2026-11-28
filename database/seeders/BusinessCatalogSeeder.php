<?php

namespace Database\Seeders;

use App\Models\CaseFile;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class BusinessCatalogSeeder extends Seeder
{
    public function run(): void
    {
        $case = CaseFile::where('scope','real')->firstOrFail();
        DB::table('pos_registers')->insertOrIgnore(['case_id'=>$case->id,'name'=>'Mostrador principal']);
        foreach (['Recepción','Congelador actual','Cocina','Exhibición y servicio'] as $area) {
            DB::table('stock_locations')->insertOrIgnore(['case_id'=>$case->id,'name'=>$area]);
        }

        $suppliers = [
            ['Despensa La Oriental','pickup',1,[],'Base documental p. 6 y SGA pp. 14–21. Muslos de pollo, pedido con un día de anticipación.'],
            ['Lácteos San Antonio','pickup',1,[],'Base documental p. 6 y SGA pp. 14–21. Suplente de muslos de pollo. Confirma fecha y presentación.'],
            ['Comerciantes de San Francisco Gotera','delivery',0,[],'GEM p. 29. Verduras y frutas, tres veces por semana. Fechas concretas pendientes.'],
            ['Tienda Jocoreña','delivery',0,[],'GEM p. 29. Granos básicos y desechables. Frecuencia según existencias.'],
            ['Supermercados de San Miguel','pickup',0,[],'GEM p. 29. Res, cerdo, pechuga y abarrotes. Contacto y compra específicos pendientes.'],
            ['Distribuidores de San Miguel','delivery',0,[],'GEM p. 29. Jugos, gaseosas y agua. Dos entregas semanales, días por confirmar.'],
            ['Pastelería Lorena','delivery',0,[2,4,6],'GEM p. 29. Repostería entregada martes, jueves y sábado. Compra o consignación por confirmar.'],
        ];
        foreach ($suppliers as [$name,$mode,$days,$schedule,$source]) {
            DB::table('stock_suppliers')->insertOrIgnore(['case_id'=>$case->id,'name'=>$name,'mode'=>$mode,
                'lead_days'=>$days,'schedule'=>json_encode($schedule,JSON_THROW_ON_ERROR),'source'=>$source]);
        }

        $items = [
            'MUSLO' => ['Muslo de pollo','Insumos','unidad',null,'SGA pp. 14–21. Reporta bolsas de unas 30 piezas en refrigeración. Presentación de compra, peso y saldo inicial pendientes.'],
            'PECHUGA' => ['Pechuga de pollo','Insumos','unidad',null,'GEM pp. 29, 64 y 68. Falta cotejar presentación de compra y peso base.'],
            'FRITO' => ['Porción de pollo frito','Cocina','porción',null,'GEM pp. 64 y 68. Confirma receta, porciones útiles y precio vigente.'],
            'GUISADO' => ['Porción de pollo guisado','Cocina','porción',null,'GEM pp. 64 y 68. Confirma receta, porciones útiles y precio vigente.'],
            'BEBIDA' => ['Bebida para combo','Bebidas','unidad',null,'GEM pp. 29 y 68. Variedad, volumen, presentación de compra y precio actual pendientes.'],
            'REPOSTERIA' => ['Repostería Lorena','Repostería','unidad',null,'GEM pp. 29 y 65. Referencias, precios y consignación requieren confirmación.'],
            'EST-MOLIDA-B' => ['Combo estudiantil carne molida con bebida','Combos','combo',275,'GEM p. 68. Media porción de carne y arroz, ensalada y dos tortillas. Confirma precio vigente, costo e impuesto.'],
            'EST-MOLIDA' => ['Combo estudiantil carne molida sin bebida','Combos','combo',225,'GEM p. 68. Precio de diagnóstico. Confirma precio vigente, costo e impuesto.'],
            'EST-PECHUGA-B' => ['Combo estudiantil pechuga con bebida','Combos','combo',275,'GEM p. 68. Media porción de pechuga y arroz, ensalada y dos tortillas. Confirma precio vigente, costo e impuesto.'],
            'EST-PECHUGA' => ['Combo estudiantil pechuga sin bebida','Combos','combo',225,'GEM p. 68. Precio de diagnóstico. Confirma precio vigente, costo e impuesto.'],
            'EST-GUISADO-B' => ['Combo estudiantil pollo guisado con bebida','Combos','combo',250,'GEM p. 68. Pollo guisado, media porción de arroz, ensalada y dos tortillas. Confirma precio vigente, costo e impuesto.'],
            'EST-GUISADO' => ['Combo estudiantil pollo guisado sin bebida','Combos','combo',225,'GEM p. 68. Precio de diagnóstico. Confirma precio vigente, costo e impuesto.'],
            'EST-FRITO-B' => ['Combo estudiantil pollo frito con bebida','Combos','combo',300,'GEM p. 68. Pollo frito, media porción de arroz, ensalada y dos tortillas. Confirma precio vigente, costo e impuesto.'],
            'EST-FRITO' => ['Combo estudiantil pollo frito sin bebida','Combos','combo',250,'GEM p. 68. Precio de diagnóstico. Confirma precio vigente, costo e impuesto.'],
        ];
        $created = [];
        foreach ($items as $sku => [$name,$family,$unit,$price,$source]) {
            $policy = $family === 'Combos' ? 'none' : 'tracked';
            $components = match ($sku) {
                'EST-FRITO-B'=>['FRITO','BEBIDA'], 'EST-FRITO'=>['FRITO'],
                'EST-GUISADO-B'=>['GUISADO','BEBIDA'], 'EST-GUISADO'=>['GUISADO'],
                default=>[],
            };
            $links = DB::table('stock_items')->where('case_id',$case->id)->whereIn('sku',$components)->pluck('id','sku');
            $parts = collect($components)->map(fn ($code) => ['item'=>$links[$code],'quantity'=>'1'])->all();
            $created[$sku] = DB::table('stock_items')->insertOrIgnore(['case_id'=>$case->id,'sku'=>$sku,'name'=>$name,'family'=>$family,
                'unit'=>$unit,'pack'=>'1','policy'=>$policy,'price'=>$price,'tax_kind'=>'pending','active'=>false,
                'source'=>$source,'components'=>$parts ? json_encode($parts,JSON_THROW_ON_ERROR) : null,
                'created_at'=>now(),'updated_at'=>now()]);
        }
        foreach (['MUSLO'=>['Despensa La Oriental','Lácteos San Antonio'],'PECHUGA'=>['Supermercados de San Miguel'],
            'BEBIDA'=>['Distribuidores de San Miguel'],'REPOSTERIA'=>['Pastelería Lorena']] as $sku=>$names) {
            if (! $created[$sku]) {
                continue;
            }
            $item = DB::table('stock_items')->where('case_id',$case->id)->where('sku',$sku)->value('id');
            foreach ($names as $index=>$name) {
                $supplier = DB::table('stock_suppliers')->where('case_id',$case->id)->where('name',$name)->value('id');
                DB::table('stock_supply_links')->insertOrIgnore(['item_id'=>$item,'supplier_id'=>$supplier,'preferred'=>$index===0]);
            }
        }
        foreach ([
            'reference.sales_day' => ['Promedio diario de ventas de GEM','USD/día',450,'Sólo contexto para planeación. El cierre y los ingresos del periodo requieren ventas observadas.','GEM p. 71, tabla 20.'],
            'reference.supply_week' => ['Promedio semanal estimado de compras de GEM','USD/semana',1650,'Orienta la planeación. La cuenta por pagar y los costos usan recepciones y facturas observadas.','GEM p. 71, costo de materias primas.'],
        ] as $key => [$label,$unit,$value,$dependency,$note]) {
            $case->inputs()->firstOrCreate(['key'=>$key],['label'=>$label,'unit'=>$unit,'value'=>$value,'dependency'=>$dependency,
                'nature'=>'estimated','note'=>$note]);
        }
    }
}

