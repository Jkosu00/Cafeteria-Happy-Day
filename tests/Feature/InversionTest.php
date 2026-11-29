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

    public function test_el_costo_atribuido_del_mayor_se_aplica_y_queda_congelado_en_la_corrida(): void
    {
        config(['happyday.demo_password'=>'contraseña-pruebas']);
        Storage::fake('local');
        $this->seed([DatabaseSeeder::class, DemoSeeder::class, DemoProduccionSeeder::class, DemoInversionSeeder::class]);
        $case = CaseFile::where('scope','demo')->firstOrFail();
        $original = $case->runs()->sole();
        $actor = User::findOrFail($original->user_id);
        $option = $case->alternatives()->where('code','A')->sole();
        $account = $case->accounts()->where('code','5103')->sole();
        $this->actingAs($actor)->patch(route('investment.update',[$case,$option]),[
            'version'=>$option->version,'name'=>$option->name,'package'=>$option->package,
            'fields'=>['maintenance'=>['value'=>'999','ledger_account'=>$account->id,'ledger_factor'=>'0.1',
                'note'=>'Atribución anual del costo registrado de servicios.']],
        ])->assertSessionHasNoErrors();
        $settings = $original->scenarioVersion->snapshot['settings'];
        $run = app(\App\Services\Inversion\GuardarCorrida::class)->base($case,$settings,$actor->id);
        $trace = $run->scenarioVersion->snapshot['alternatives']['A']['fields']['maintenance']['ledger'];
        $this->assertSame('2000.00',$trace['net']);
        $this->assertEquals(200,$trace['value']);
        $this->assertEquals(999,$trace['captured_value']);
        $this->assertCount(1,$trace['lines']);
        $score = $run->indicators()->where('alternative','A')->sole()->data;
        $this->assertEquals(200,$score['breakdown']['maintenance']);
        $this->assertEqualsWithDelta(228.31490-140*3.6047762,$score['before']['vpn'],.01);
        $ab = collect($original->comparison['deltas'])->first(fn ($row)=>$row['target']==='B' && $row['base']==='A');
        $this->assertEqualsWithDelta(-52.461263,$ab['incremental']['before']['vpn'],.00001);
        $this->assertEqualsWithDelta(-150,$ab['incremental']['before']['flows'][0],.00001);
        $rate = $ab['incremental']['before']['tir']/100;
        $this->assertLessThan(.12,$rate);
        $this->assertEqualsWithDelta(0,-150+23.91*array_sum(array_map(fn ($year)=>1/(1+$rate)**$year,range(1,5)))+20/(1+$rate)**5,0.0001);
        $this->assertNotNull($ab['incremental']['after']);
        $this->get(route('investment.compare',[$case,$run]))->assertOk()->assertSee('origen en mayor')->assertSee('TIR incremental');
        $case->inputs()->where('key','alt.A.maintenance')->firstOrFail()->update([
            'ledger_source'=>['account_id'=>$account->id,'factor'=>'0.2'],
        ]);
        $changed = app(\App\Services\Inversion\GuardarCorrida::class)->base($case,$settings,$actor->id);
        $this->assertEquals(400,$changed->indicators()->where('alternative','A')->sole()->data['breakdown']['maintenance']);
        $this->assertEquals(200,$run->fresh()->indicators()->where('alternative','A')->sole()->data['breakdown']['maintenance']);
        unset($settings['period_id']);
        $unmapped = app(\App\Services\Inversion\GuardarCorrida::class)->base($case,$settings,$actor->id);
        $this->assertNull($unmapped->indicators()->where('alternative','A')->sole()->data['before']);
    }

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
