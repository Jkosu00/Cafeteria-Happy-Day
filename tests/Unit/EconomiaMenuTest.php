<?php

namespace Tests\Unit;

use App\Services\Operacion\AnalisisMenu;
use PHPUnit\Framework\TestCase;

class EconomiaMenuTest extends TestCase
{
    public function test_mezcla_ponderada_y_escenario_no_rentable(): void
    {
        // 60 A at $4/$2 and 40 B at $9/$4. Variable total $280, sales $600.
        $menu = new AnalisisMenu();
        $base = $menu->scenario('100',60000,28000,16000,[]);
        self::assertSame('30000',$base['money']);
        self::assertSame('50',$base['units']);
        self::assertSame(16000,$base['points'][2]['result']);
        $loss = $menu->scenario('100',60000,28000,16000,['price'=>'-60','volume'=>'-50']);
        self::assertNull($loss['money']);
        self::assertSame(-18000,$loss['points'][2]['result']);
        self::assertNull($menu->scenario('100',28000,28000,16000,[])['units']);
        self::assertSame('2',$menu->scenario('1',3,1,1,[])['money']);
    }

    public function test_umbral_ponderado_cuatro_cuadrantes_y_sin_ventas(): void
    {
        $catalog = collect(); $activity = collect();
        foreach ([[40,300],[40,100],[10,300],[10,100],[0,0]] as $index=>[$qty,$margin]) {
            $catalog->push((object)['id'=>$index,'name'=>"P$index",'family'=>'Menú']);
            if ($qty) $activity->push((object)['id'=>$index,'revenue'=>500*$qty,'cost'=>(500-$margin)*$qty,
                'waste'=>0,'covered'=>1,'lines'=>1,'sold'=>$qty,'refunds'=>0,'discount'=>0]);
        }
        $menu = new AnalisisMenu();
        $result = $menu->evaluate($catalog,$activity);
        self::assertSame(['Estrellas','Caballos de batalla','Enigmas','Perros','Sin ventas'],$result['rows']->pluck('class')->all());
        self::assertSame('14.00',$result['threshold']);
        self::assertSame('2.0000',$result['average']);
        self::assertNull($menu->evaluate($catalog,$activity->take(1))['threshold']);
    }
}
