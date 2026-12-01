<?php

namespace Tests\Feature;

use App\Models\CaseFile;
use App\Models\User;
use App\Services\Contabilidad\Libro;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ContabilidadTest extends TestCase
{
    use RefreshDatabase;

    public function test_recorrido_contable_y_rechazo_del_centavo(): void
    {
        Storage::fake('local');
        $case = (new DatabaseSeeder)->prepare('demo', 'Demostración Happy Day');
        $real = (new DatabaseSeeder)->prepare('real', 'Expediente real');
        $user = User::factory()->create(['password' => 'contraseña-pruebas']);
        DB::table('memberships')->insert(['case_id' => $case->id, 'user_id' => $user->id, 'role' => 'accounting']);
        $this->post('/login', ['email' => $user->email, 'password' => 'contraseña-pruebas'])->assertRedirect('/inicio');
        $this->assertAuthenticatedAs($user);
        $this->get(route('cases.show', $real))->assertForbidden();
        $this->get(route('cases.show', $case))->assertOk();
        $this->post(route('periods.store', $case), ['month' => '2026-11'])->assertRedirect();
        $period = $case->periods()->firstOrFail();
        $this->get(route('periods.show', [$case, $period]))->assertOk()->assertSee('Nueva operación');
        $form = route('operations.create', [$case, $period]);
        $this->get($form)->assertOk()->assertSee('Subir evidencia');
        $cash = $case->accounts()->where('code', '1101')->firstOrFail();
        $sales = $case->accounts()->where('code', '4101')->firstOrFail();
        $payload = [
            'reference' => 'VENTA-001', 'description' => 'Venta de prueba con soporte', 'posted_on' => '2026-11-27', 'kind' => 'regular', 'type' => 'sale',
            'file' => UploadedFile::fake()->createWithContent('evidencia.txt', 'Respaldo de prueba'),
            'lines' => [['account_id' => $cash->id, 'debit' => '100.00'], ['account_id' => $sales->id, 'credit' => '100.00']],
        ];
        $this->from($form)->post(route('operations.store', [$case, $period]), $payload)->assertRedirect();
        $entry = $period->entries()->firstOrFail();
        $this->assertSame('draft', $entry->status);
        $this->assertSame('0.00', app(Libro::class)->mayor($case, $period, $cash->id)['balance']);
        $this->get(route('entries.show', [$case, $entry]))->assertOk()->assertSee('Publicar asiento');
        $this->get(route('evidence.download', [$case, $entry->movement->evidence]))->assertDownload();

        $published = route('entries.publish', [$case, $entry]);
        $this->post($published, ['version' => 1])->assertRedirect(route('entries.show', [$case, $entry]));
        $this->post($published, ['version' => 1])->assertRedirect();
        $this->get(route('periods.ledger', [$case, $period, 'account' => $cash->id]))->assertOk()->assertSee('100.00')->assertSee('Venta de prueba con soporte');
        $this->assertSame(2, $period->fresh()->next_number);

        $payload['reference'] = 'VENTA-DESCUADRE';
        $payload['description'] = 'Diferencia de un centavo';
        $payload['lines'][1]['credit'] = '99.99';
        $this->post(route('operations.store', [$case, $period]), $payload)->assertRedirect();
        $bad = $period->entries()->latest('id')->firstOrFail();
        $this->postJson(route('entries.publish', [$case, $bad]), ['version' => 1])->assertUnprocessable()->assertJsonValidationErrors('asiento')
            ->assertJsonPath('errors.asiento.0', 'Asiento descuadrado. Diferencia de USD 0.01. Corrige el debe y el haber.');
        $this->assertSame('draft', $bad->fresh()->status);
        $this->assertSame('100.00', app(Libro::class)->mayor($case, $period, $cash->id)['balance']);
        $this->assertSame(2, $period->fresh()->next_number);

        $correction = $payload;
        unset($correction['file']);
        $correction['evidence_id'] = $bad->movement->evidence_id;
        $correction['lines'][1]['credit'] = '100.00';
        $correction['version'] = '1';
        $update = route('entries.update', [$case, $bad]);
        $this->patch($update, $correction)->assertRedirect(route('entries.show', [$case, $bad]));
        $this->patch($update, $correction)->assertConflict();
        $this->post(route('entries.publish', [$case, $bad]), ['version' => '2'])->assertRedirect();
        $this->assertSame('published', $bad->fresh()->status);
        $this->assertSame('200.00', app(Libro::class)->mayor($case, $period, $cash->id)['balance']);

        $payload['reference'] = 'OTRO-MES';
        $payload['posted_on'] = '2026-12-01';
        $this->postJson(route('operations.store', [$case, $period]), $payload)->assertUnprocessable()->assertJsonValidationErrors('posted_on');
        $payload['posted_on'] = '2026-11-27';
        $cash->update(['active' => false]);
        $this->postJson(route('operations.store', [$case, $period]), $payload)->assertUnprocessable()->assertJsonValidationErrors('lines.0.account_id');
    }

    public function test_caso_contable_conciliado_y_privacidad(): void
    {
        config(['happyday.demo_password' => 'contraseña-pruebas', 'happyday.demo_email' => 'demo@example.test']);
        Storage::fake('local');
        $this->seed(DatabaseSeeder::class);
        $this->seed(DemoSeeder::class);
        $case = CaseFile::where('scope', 'demo')->firstOrFail();
        $real = CaseFile::where('scope', 'real')->firstOrFail();
        $demo = User::where('email', 'demo@example.test')->firstOrFail();
        $period = $case->periods()->firstOrFail();
        $book = app(Libro::class);
        $this->assertSame('closed', $period->status);
        $this->assertSame('860.00', $book->mayor($case, $period, $case->accounts()->where('code', '1101')->value('id'))['balance']);
        $sheet = $book->worksheet($case, $period);
        $this->assertSame('660.00', $sheet['result']);
        $this->assertSame('25860.00', $sheet['assets']);
        $this->assertSame(38700.0, $sheet['rows']->sum(fn ($row) => max(0, (float) $row['adjusted'])));
        $this->actingAs($demo)->get(route('periods.worksheet', [$case, $period]))->assertOk()->assertSee('25,860.00');
        $file = $case->evidence()->firstOrFail();
        $this->delete(route('entries.discard', [$case, $period->entries()->firstOrFail()]))->assertConflict();
        $this->get(route('evidence.download',[$real, $file]))->assertForbidden();
        $this->assertDatabaseCount('movements',6);
        $this->assertSame(0,$real->movements()->count());
    }
}
