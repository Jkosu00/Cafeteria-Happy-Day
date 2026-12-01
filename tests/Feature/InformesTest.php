<?php

namespace Tests\Feature;

use App\Models\CaseFile;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DemoInversionSeeder;
use Database\Seeders\DemoProduccionSeeder;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class InformesTest extends TestCase
{
    use RefreshDatabase;

    public function test_contraste_informe_privado_y_defensa_anonimizada(): void
    {
        Storage::fake('local');
        config(['happyday.demo_password' => 'contraseña-pruebas', 'happyday.demo_email' => 'demo@example.test', 'happyday.demo_review_password' => 'contraseña-revisión']);
        $this->seed([DatabaseSeeder::class, DemoSeeder::class, DemoProduccionSeeder::class, DemoInversionSeeder::class]);
        $case = CaseFile::where('scope', 'demo')->firstOrFail();
        $real = CaseFile::where('scope', 'real')->firstOrFail();
        $demo = User::where('email', 'demo@example.test')->firstOrFail();
        $reviewer = User::where('email', 'revision@happyday.local')->firstOrFail();
        $run = $case->runs()->firstOrFail();
        $this->actingAs($demo)->get(route('reports.index', [$case, 'run' => $run->id]))->assertOk()->assertSee('Verificación cruzada');
        $this->postJson(route('reports.store', [$case, $run]), ['state' => 'verified', 'audience' => 'internal'])
            ->assertUnprocessable()->assertJsonValidationErrors('report');
        $this->actingAs($reviewer)->post(route('evidence.store', $case), [
            'kind' => 'manual', 'title' => 'Memoria de ejemplo para control', 'origin' => 'Cuaderno del revisor', 'locator' => 'Folio 4', 'document_date' => '2026-11-27',
            'file' => UploadedFile::fake()->createWithContent('manual.txt', 'Memoria académica independiente de prueba'),
        ])->assertRedirect();
        $manual = $case->evidence()->where('kind', 'manual')->firstOrFail();
        $data = ['alternative' => 'A', 'indicator' => 'vpn', 'manual' => '228.31', 'procedure' => '-557.95 + 209.46 × 3.6047762 + 55 × 0.5674269. Cinco años.', 'evidence_id' => $manual->id];
        $this->actingAs($demo)->postJson(route('reports.control', [$case, $run]), $data)->assertForbidden();
        $this->actingAs($reviewer)->post(route('reports.control', [$case, $run]), $data)->assertRedirect();
        $this->assertTrue($run->controls()->firstOrFail()->within_tolerance);
        $service = app(\App\Services\Informes\ReportService::class);
        $this->assertStringContainsString('A · CAUE · Después de impuesto',implode(' ', $service->blockers($case,$run)));
        $this->postJson(route('reports.control',[$case,$run]),array_replace($data,['indicator'=>'vpn_after','manual'=>'99']))
            ->assertUnprocessable()->assertJsonValidationErrors('explanation');
        $this->post(route('reports.control',[$case,$run]),array_replace($data,['indicator'=>'vpn_after','manual'=>'98.85']))
            ->assertSessionHasNoErrors();
        $this->post(route('reports.control',[$case,$run]),array_replace($data,[
            'alternative'=>'R','indicator'=>'tir','manual'=>null,'indeterminate'=>true,
            'procedure'=>'Los flujos diferenciales respecto a la base son nulos y no admiten una raíz única.',
        ]))->assertSessionHasNoErrors();
        $this->assertDatabaseHas('controls',['run_id'=>$run->id,'indicator'=>'tir','indeterminate'=>true,'manual'=>null]);
        $this->assertStringNotContainsString('A · VPN · Después de impuesto requiere',implode(' ', $service->blockers($case,$run)));
        $ids = array_keys($service->metricsFor($run,$run->indicators()->where('alternative','A')->sole()->data,'A'));
        $this->assertContains('tir_delta_after:R',$ids);
        $this->assertContains('vpn_delta_after:R',$ids);
        $this->postJson(route('reports.control',[$case,$run]),array_replace($data,[
            'alternative'=>'C','indicator'=>'tir','manual'=>null,'indeterminate'=>true,
        ]))->assertUnprocessable()->assertJsonValidationErrors('manual');


        $this->actingAs($demo);
        foreach (['internal', 'defense'] as $audience) {
            $request = ['state' => 'preliminary', 'audience' => $audience];
            $this->post(route('reports.store', [$case, $run]), $request)->assertRedirect();
            $this->post(route('reports.store', [$case, $run]), $request)->assertRedirect();
            $report = $case->reports()->where('audience', $audience)->firstOrFail();
            $pdf = $this->get(route('reports.pdf', [$case, $report]))->assertOk()->assertHeader('Content-Type', 'application/pdf');
            $this->assertStringStartsWith('%PDF-', $pdf->getContent());
            $this->get(route('reports.pdf', [$real, $report]))->assertForbidden();
            if ($audience === 'defense') {
                $this->assertArrayNotHasKey('annexes', $report->snapshot);
                $this->assertArrayNotHasKey('source', $report->snapshot);
            } else {
                $html = view('informes.pdf', ['case' => $case, 'report' => $report, 'data' => $report->snapshot, 'visibleEvidence' => []])->render();
                $this->assertStringContainsString('<h3>Después de impuesto</h3>', $html);
                $after = $report->snapshot['indicators']['A']['after'];
                foreach (['vpn', 'tir', 'caue', 'bc'] as $metric) {
                    $this->assertStringContainsString('<td class="num">'.number_format($after[$metric], $metric === 'bc' ? 3 : 2).'</td>', $html);
                }
                $this->actingAs($reviewer)->get(route('reports.pdf', [$case, $report]))->assertForbidden();
                $this->actingAs($demo);
            }
        }
        $this->assertSame(2, $case->reports()->count());
        $this->get(route('reports.csv', [$case, $run]))->assertOk()->assertDownload('happy-day-flujos-'.$run->id.'.csv');
        $this->get(route('reports.defense', [$case, $run]))->assertOk()->assertSee('Modo defensa')->assertDontSee('Cuaderno del revisor')->assertDontSee('logo-original');
    }
}
