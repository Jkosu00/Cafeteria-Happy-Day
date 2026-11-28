<?php

namespace Tests\Unit\Inversion;

use App\Services\Inversion\Depreciacion;
use App\Services\Inversion\FlujoIncremental;
use App\Services\Inversion\Indicadores;
use PHPUnit\Framework\TestCase;

class UmbralTest extends TestCase
{
    public function test_ahorro_desconocido_cero_y_perdida_con_umbral_consistente_antes_y_despues(): void
    {
        $engine=new FlujoIncremental(new Indicadores,new Depreciacion);
        $input=[
            'investment'=>300,'working_capital'=>50,'recovery'=>40,'energy_use'=>.5,'days'=>300,'tariff'=>.2,
            'maintenance'=>10,'supplies'=>0,'work'=>0,'opportunity'=>10,'retirement'=>15,'resale'=>80,
            'asset_cost'=>300,'book_residual'=>20,'life'=>5,'fiscal_life'=>5,'exit_tax_rule'=>1,'fiscal_book_exit'=>20,
        ];
        $settings=['years'=>5,'perspective'=>'economic','rate'=>.12,'tax_rate'=>.25];
        $unknown=$engine->execute($input,$settings,false,[],['method'=>'unknown']);
        $this->assertNull($unknown['before']);
        $this->assertNotNull($unknown['cost']['caue']);
        $this->assertEqualsWithDelta(11.25,$unknown['terminal']['tax'],.000001);
        foreach ([false,true] as $after) {
            $value=$engine->breakEven($unknown['profile'],17.,$after);
            $run=$engine->execute($input,$settings,false,[],['method'=>'monthly','monthly'=>$value]);
            $this->assertEqualsWithDelta(17.,$run[$after ? 'after' : 'before']['vpn'],.0000001);
        }
        $zero=$engine->execute($input,$settings,false,[],['method'=>'monthly','monthly'=>0]);
        $worse=$engine->execute($input,$settings,false,[],['method'=>'quantity','avoided_kg'=>-6,'avoidable_price'=>5]);
        $this->assertSame(0.,$zero['breakdown']['benefit']);
        $this->assertSame(-360.,$worse['breakdown']['benefit']);
        $this->assertLessThan($zero['before']['vpn'],$worse['before']['vpn']);
        $pilot=$engine->execute($input+['baseline_kg'=>100,'baseline_loss'=>10,'pilot_kg'=>100,'pilot_loss'=>12,'annual_kg'=>1000,'avoidable_kg_cost'=>5],$settings);
        $this->assertEqualsWithDelta(-100.,$pilot['breakdown']['benefit'],.0000001);
    }
}

