<?php

namespace Tests\Feature;

use App\Models\CaseFile;
use App\Models\Recipe;
use App\Models\User;
use App\Services\Costos\CostearLote;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DemoProduccionSeeder;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class CostosTest extends TestCase
{
    use RefreshDatabase;

    public function test_lote_del_dossier_y_preservacion_del_expediente(): void
    {
        Storage::fake('local');
        config(['happyday.demo_password' => 'contraseña-pruebas', 'happyday.demo_email' => 'demo@example.test']);
        $this->seed([DatabaseSeeder::class, DemoSeeder::class, DemoProduccionSeeder::class]);
        $case = CaseFile::where('scope', 'demo')->firstOrFail();
        $batch = $case->batches()->firstOrFail();
        $stats = app(CostearLote::class)->execute($batch);
        foreach (['portionsTotal' => 52.50, 'unit' => 1.75, 'withoutPackage' => 1.68, 'withPackage' => 1.89] as $indicator => $expected) {
            $this->assertEqualsWithDelta($expected, $stats[$indicator], 0.000001);
        }
        $this->assertNull($stats['coverage']);
        $this->assertNull($stats['lossRate']);
        $this->assertSame(0, CaseFile::where('scope', 'real')->first()->batches()->count());
        $this->actingAs(User::where('email', 'demo@example.test')->firstOrFail());
        $this->get(route('costs.index', $case))->assertOk()->assertSee($batch->code);
        $this->get(route('costs.show', [$case, $batch]))->assertOk()->assertSee('USD 1.75')->assertSee('USD 52.50');
    }

    public function test_bitacora_idempotente_merma_y_cobertura(): void
    {
        $case = (new DatabaseSeeder)->prepare('real', 'Expediente real');
        $user = User::factory()->create();
        DB::table('memberships')->insert(['case_id' => $case->id, 'user_id' => $user->id, 'role' => 'accounting']);
        $this->actingAs($user);
        $period = $case->periods()->create(['starts_on' => '2026-11-01', 'ends_on' => '2026-11-30']);
        $recipe = Recipe::create(['case_id' => $case->id, 'name' => 'Pollo', 'version' => 1]);
        $data = [
            'code' => 'POL-01', 'recipe_id' => $recipe->id, 'period_id' => $period->id, 'made_on' => '2026-11-11', 'portions' => 0,
            'processed_kg' => 10, 'planned_controls' => ['storage' => 1, 'cook' => 1],
        ];
        $this->postJson(route('costs.store', $case), $data)->assertUnprocessable()->assertJsonValidationErrors('portions');
        $data['portions'] = 30;
        $this->post(route('costs.store', $case), $data)->assertRedirect();
        $batch = $case->batches()->firstOrFail();
        $url = route('costs.event', [$case, $batch]);
        $base = ['responsible' => 'P01', 'observed_at' => '2026-11-11T10:00'];
        $reading = $base + ['event_key' => 'MED-01', 'stage' => 'storage', 'kind' => 'reading', 'value' => -12.5, 'unit' => 'C', 'instrument' => 'Sonda'];
        $this->post($url, $reading)->assertRedirect();
        $this->assertSame(.5, app(CostearLote::class)->execute($batch->fresh())['coverage']);
        $this->post($url, array_replace($reading, ['event_key' => 'MED-02', 'stage' => 'cook', 'value' => 74]))->assertRedirect();
        $discard = $base + ['event_key' => 'MER-01', 'stage' => 'cook', 'kind' => 'loss', 'kg' => 1, 'cause' => 'Exceso de cocción', 'avoidable_cost_kg' => 3, 'storage_related' => 1];
        $this->post($url, $discard)->assertRedirect();
        $this->post($url, $discard)->assertRedirect();
        $this->postJson($url, array_replace($discard, ['event_key' => 'MER-02', 'kg' => 11]))->assertUnprocessable()->assertJsonValidationErrors('kg');
        $this->assertDatabaseCount('batch_events', 3);
        $this->assertDatabaseCount('losses', 1);
        $this->assertFalse($batch->losses()->firstOrFail()->storage_related);
        $stats = app(CostearLote::class)->execute($batch->fresh());
        $this->assertEquals(1, $stats['lossKg']);
        $this->assertEquals(0, $stats['storageKg']);
        $this->assertEquals(3,$stats['lossCost']);
    }
}
