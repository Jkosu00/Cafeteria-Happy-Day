<?php

namespace Tests\Unit\Inversion;

use App\Models\Alternative;
use App\Services\Inversion\CompararAlternativas;
use App\Services\Inversion\Depreciacion;
use PHPUnit\Framework\TestCase;

class FactibilidadTest extends TestCase
{
    public function test_factibilidad_y_costo_del_servicio_comparable(): void
    {
        $thresholds = ['pf' => .5674269, 'ap' => .2774097];
        $comp = new CompararAlternativas;
        $results = [];
        $alternatives = [];
        foreach (['R' => [0, 0, 0, 0], 'C' => [450, 138.95, 120, 0], 'A' => [210, 557.95, 200, 55], 'B' => [120, 707.95, 250, 75]] as $code => [$vpn,$initial,$cost,$salvage]) {
            $results[$code] = ['before' => ['vpn' => $vpn], 'breakdown' => ['initial' => $initial, 'annual_cost' => $cost, 'salvage' => $salvage]];
            $alternatives[$code] = ['checks' => array_fill_keys(array_keys(Alternative::criteria()), ['state' => 'pass']), 'reference_budget' => $initial];
        }
        $this->assertSame('C', $comp->execute($results, $alternatives, $thresholds)['winner']);
        $alternatives['C']['checks']['capacity']['state'] = 'pending';
        $this->assertSame('Decisión pendiente', $comp->execute($results, $alternatives, $thresholds)['state']);
        foreach ($alternatives as &$alternative) {
            $alternative['checks']['service']['state'] = 'fail';
        }
        unset($alternative);
        $this->assertSame('Revisar alternativas', $comp->execute($results, $alternatives, $thresholds)['state']);
    }

    public function test_desglose_capitalizable_y_gastos_por_partida(): void
    {
        $depreciation = new Depreciacion;
        $assets = [
            ['name' => 'Sonda', 'classification' => 'capital', 'cost' => 90, 'residual' => 15, 'life' => 3, 'fiscal_life' => 3],
            ['name' => 'Registro', 'classification' => 'first_use', 'cost' => 20, 'residual' => null, 'life' => null, 'fiscal_life' => null],
            ['name' => 'Instalación', 'classification' => 'capital', 'cost' => 30, 'residual' => 0, 'life' => 3, 'fiscal_life' => null],
        ];
        $digits = $depreciation->assets($assets, 3, 'digits');
        $this->assertEquals(120, $digits['total'][1]['opening']);
        $this->assertEquals(15, $digits['total'][3]['closing']);
        $this->assertCount(2, $digits['schedules']);
        $this->assertNull($depreciation->assets($assets, 3, 'straight', true));
        $this->assertEquals(0, $depreciation->assets([$assets[1]], 3, 'straight')['total'][1]['depreciation']);
    }
}
