<?php

namespace Tests\Feature;

use App\Models\CaseFile;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DemoInversionSeeder;
use Database\Seeders\DemoProduccionSeeder;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class InversionTest extends TestCase
{
    use RefreshDatabase;

    public function test_versiones_sensibilidad_pendientes_y_trazabilidad(): void
    {
        config(['happyday.demo_password' => 'contraseña-pruebas', 'happyday.demo_email' => 'demo@example.test']);
        Storage::fake('local');
        $this->seed([DatabaseSeeder::class, DemoSeeder::class, DemoProduccionSeeder::class, DemoInversionSeeder::class]);
        $case = CaseFile::where('scope', 'demo')->firstOrFail();
        $demo = User::where('email', 'demo@example.test')->firstOrFail();
        $original = $case->runs()->firstOrFail();
        $this->actingAs($demo);
        $this->get(route('investment.index', $case))->assertOk()->assertSee('Control con equipo actual');
        $this->get(route('investment.compare', [$case, $original]))->assertOk()->assertSee('138.95')->assertSee('228.31')->assertSee('Decisión pendiente')->assertSee('LOTE-DEMO-030');
        $this->assertNull($original->comparison['winner']);
        $this->assertEqualsWithDelta(74.55, $original->comparison['deltas'][2]['threshold'], .02);
        $url = route('investment.sensitivity', [$case, $original]);
        $data = ['name' => 'Prueba menor merma', 'benefit_change' => -20, 'tariff_change' => 0, 'investment_change' => 0];
        $this->post($url, $data)->assertRedirect();
        $copy = $case->runs()->latest('id')->firstOrFail();
        $this->get(route('investment.compare', [$case, $copy]))->assertOk()->assertSee('-161.00')->assertSee('-256.72');
        $this->post($url, $data)->assertRedirect(route('investment.compare', [$case, $copy]));
        $this->assertSame(2, $case->runs()->count());
        $this->assertEqualsWithDelta(228.31, $original->indicators()->where('alternative', 'A')->firstOrFail()->data['before']['vpn'], .01);
        $this->assertSame(0, CaseFile::where('scope', 'real')->firstOrFail()->runs()->count());
    }
}
