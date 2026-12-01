<?php

namespace Tests\Unit\Inversion;

use App\Services\Inversion\CompararAlternativas;
use App\Services\Inversion\Depreciacion;
use App\Services\Inversion\FlujoIncremental;
use App\Services\Inversion\Indicadores;
use PHPUnit\Framework\TestCase;

class MotorTest extends TestCase
{
    private function control(string $code): array
    {
        $a = ['investment' => 557.95, 'benefit' => 540, 'energy_use' => 1.8, 'days' => 365, 'tariff' => .22, 'maintenance' => 60, 'supplies' => 48,
            'work' => 0, 'opportunity' => 78, 'resale' => 55, 'retirement' => 0, 'working_capital' => 0, 'recovery' => 0, 'asset_cost' => 384, 'book_residual' => 55,
            'life' => 5, 'fiscal_life' => 5];

        return $code === 'A' ? $a : array_replace($a, ['investment' => 707.95, 'benefit' => 600, 'energy_use' => 2.1, 'maintenance' => 72, 'resale' => 75, 'asset_cost' => 524, 'book_residual' => 75]);
    }

    public function test_reproduce_indicadores_flujos_y_dos_metodos_del_dossier(): void
    {
        $engine = new FlujoIncremental(new Indicadores, new Depreciacion);
        $settings = ['rate' => .12, 'years' => 5, 'tax_rate' => .25, 'perspective' => 'economic', 'demo_tax_convention' => true];
        foreach (['A' => [228.31, 26.97, 476.66, 1.131, 98.85, 55, -161.00], 'B' => [175.85, 21.24, 551.22, 1.087, 46.47, 75, -256.72]] as $code => $expected) {
            $evaluation = $engine->execute($this->control($code), $settings);
            foreach (['vpn', 'tir', 'caue', 'bc'] as $i => $key) {
                $this->assertEqualsWithDelta($expected[$i], $evaluation['before'][$key], $key === 'bc' ? .0005 : .01);
            }
            $this->assertEqualsWithDelta($expected[4], $evaluation['after']['vpn'], .01);
            $this->assertEquals($expected[5], $evaluation['digits'][5]['closing']);
            $this->assertEquals($expected[5], $evaluation['straight'][5]['closing']);
            $this->assertEqualsWithDelta($expected[6], $engine->execute($this->control($code), $settings + ['benefit_change' => -.2])['before']['vpn'], .01);
        }
        $cash = $engine->execute($this->control('A'), array_replace($settings, ['perspective' => 'cash']));
        $this->assertEqualsWithDelta(287.46, $cash['rows'][1]['net'], .0001);
        $this->assertEqualsWithDelta(209.46, 540 - $cash['breakdown']['economic_cost'], .0001);
        $this->assertCount(12, $engine->execute(['investment' => 138.95], $settings)['missing']);
    }

    public function test_separa_el_retiro_neto_de_la_recuperacion_del_capital_en_beneficio_costo(): void
    {
        $engine = new FlujoIncremental(new Indicadores, new Depreciacion);
        $input = array_replace($this->control('A'), [
            'investment' => 50, 'working_capital' => 50, 'recovery' => 50, 'resale' => 10, 'retirement' => 40,
            'benefit' => 0, 'energy_use' => 0, 'maintenance' => 0, 'supplies' => 0, 'opportunity' => 0,
            'exit_tax_rule' => 0, 'asset_cost' => 50, 'book_residual' => 10, 'life' => 1, 'fiscal_life' => 1,
        ]);
        $result = $engine->execute($input, ['rate' => 0, 'years' => 1, 'tax_rate' => .25, 'perspective' => 'cash']);

        $this->assertEquals(50, $result['rows'][1]['benefits']);
        $this->assertEquals(30, $result['rows'][1]['cost']);
        foreach (['before', 'after'] as $basis) {
            $this->assertEquals(-80, $result[$basis]['vpn']);
            $this->assertEquals(80, $result[$basis]['caue']);
            $this->assertEqualsWithDelta(50 / 130, $result[$basis]['bc'], 1e-10);
        }
    }

    public function test_limites_tasas_tir_y_vida_economica(): void
    {
        $math = new Indicadores;
        $this->assertEquals(3, $math->factors(0, 3)['pa']);
        $this->assertEquals(1 / 3, $math->factors(0, 3)['ap']);
        $this->assertSame(0., $math->irr([-300, 100, 100, 100])['rate']);
        $this->assertNull($math->irr([-100, -20, -20])['rate']);
        $this->assertStringContainsString('no concluyente', $math->irr([-100, 230, -132])['status']);
        $this->assertNull($math->calculate([['net' => 0, 'cost' => 0, 'benefits' => 0, 'factor' => 1, 'salvage' => 0]], .12, 5)['bc']);
        $life = (new CompararAlternativas)->life(100, 0, [10, 30], [80, 50]);
        $this->assertEquals([1 => 30, 2 => 45], $life['years']);
        $this->assertSame(1, $life['best']);
        $this->expectException(\InvalidArgumentException::class);
        $math->factors(.12, 0);
    }

    public function test_rechaza_residual_mayor_al_costo(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        (new Depreciacion)->table(100,101,5,5,'straight');
    }
}
