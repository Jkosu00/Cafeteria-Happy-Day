<?php

namespace Tests\Feature;

use App\Models\PeriodCost;
use App\Models\User;
use App\Services\Costos\CosteoPeriodo;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class CosteoPeriodoTest extends TestCase
{
    use RefreshDatabase;

    public function test_costeo_parcial_agregado_y_directo_sin_lotes(): void
    {
        $case=(new DatabaseSeeder)->prepare('demo','Demostración Happy Day');
        $user=User::factory()->create();
        DB::table('memberships')->insert(['case_id'=>$case->id,'user_id'=>$user->id,'role'=>'accounting']);
        $period=$case->periods()->create(['starts_on'=>'2026-11-01','ends_on'=>'2026-11-30','status'=>'closed']);
        $this->actingAs($user);
        $url=route('periods.cost.store',[$case,$period]);
        $page=route('periods.cost',[$case,$period]);
        $partial=['method'=>'process','origin'=>'Resumen del mes','nature'=>'estimated','material_method'=>'inventory',
            'initial_material'=>100,'purchases'=>600,'final_material'=>200,'labor'=>220,'wip'=>'yes','initial_wip'=>20,
            'final_wip'=>40,'portions'=>400];
        $this->post($url,$partial)->assertRedirect();
        $this->get($page)->assertOk()->assertSee('Costo parcial')->assertSee('indirectos atribuibles');
        $this->post($url,$partial+['overhead'=>100])->assertRedirect();
        $this->get($page)->assertOk()->assertSee('USD 2.00')->assertSee('USD 800.00');
        $this->postJson($url,['method'=>'direct','origin'=>'Documento de costo','nature'=>'documented','unit_cost'=>1.88])
            ->assertUnprocessable()->assertJsonValidationErrors('evidence_id');
        $this->post($url,['method'=>'direct','origin'=>'Cotización de referencia','nature'=>'estimated','unit_cost'=>1.88])->assertRedirect();
        $cost=PeriodCost::firstOrFail();
        $this->assertEquals(1.88,app(CosteoPeriodo::class)->calculate($cost->method,$cost->inputs)['unit']);
        $this->assertDatabaseCount('batches',0);
    }
}

