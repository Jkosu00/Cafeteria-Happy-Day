<?php

namespace Tests\Feature;

use App\Models\ImportBatch;
use App\Models\User;
use App\Services\Contabilidad\ImportarLibro;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ImportacionTest extends TestCase
{
    use RefreshDatabase;

    public function test_revisa_y_confirma_un_lote_atomico_sin_duplicar(): void
    {
        $case = (new DatabaseSeeder)->prepare('demo', 'Demostración Happy Day');
        $user = User::factory()->create();
        DB::table('memberships')->insert(['case_id' => $case->id, 'user_id' => $user->id, 'role' => 'accounting']);
        $period = $case->periods()->create(['starts_on' => '2026-11-01', 'ends_on' => '2026-11-30']);
        $this->actingAs($user);
        $source = route('imports.preview', [$case, $period]);
        $header = "ID asiento,Fecha,Código cuenta,Concepto,Debe USD,Haber USD,ID movimiento,Evidencia\n";
        $row1 = "A-1,2026-11-10,1101,Venta 1,100.00,,MV-1,\n";
        $bad = $header.$row1."A-1,2026-11-10,4101,Venta 1,,99.99,MV-1,\n";
        $ok = $header.$row1."A-1,2026-11-10,4101,Venta 1,,100.00,MV-1,\n";
        $upload = fn ($content) => ['sheet' => 'Diario', 'file' => UploadedFile::fake()->createWithContent('diario.csv', $content)];
        $this->post($source, $upload($bad))->assertRedirect();
        $failed = ImportBatch::firstOrFail();
        $this->assertSame('invalid', $failed->state);
        $this->get(route('imports.index', [$case, $period, 'lote' => $failed->id]))->assertOk()->assertSee('diferencia USD 0.01');
        $this->postJson(route('imports.confirm', [$case, $period, $failed]))->assertUnprocessable();
        $this->assertDatabaseCount('entries', 0);

        $this->post($source, $upload($ok))->assertRedirect();
        $ready = ImportBatch::latest('id')->firstOrFail();
        $this->assertSame('preview', $ready->state);
        $this->post(route('imports.confirm', [$case, $period, $ready]))->assertRedirect();
        $this->post(route('imports.confirm', [$case, $period, $ready]))->assertRedirect();
        $this->post($source, $upload($ok))->assertRedirect();
        $this->assertDatabaseCount('entries', 1);
        $this->assertDatabaseCount('movements', 1);
        $this->assertDatabaseCount('lines', 2);
        $this->assertDatabaseCount('import_batches', 2);
        $entry = $case->entries()->firstOrFail();
        $this->post(route('entries.publish', [$case, $entry]), ['version' => 1])->assertRedirect();
        $this->assertSame('published', $entry->fresh()->status);

        $this->post($source, $upload($header))->assertRedirect();
        $empty = ImportBatch::latest('id')->firstOrFail();
        $this->get(route('imports.index', [$case, $period, 'lote' => $empty->id]))->assertOk()
            ->assertSee('El archivo no contiene movimientos, asientos ni datos pendientes para importar.');
        $this->postJson(route('imports.confirm', [$case, $period, $empty]))
            ->assertUnprocessable()->assertJsonValidationErrors('file');
        $this->assertSame('preview', $empty->fresh()->state);
    }

    public function test_lee_la_plantilla_original_sin_promover_formulas_a_hechos(): void
    {
        $file = base_path('docs/plan/fuentes/Base_de_trabajo_Happy_Day.xlsx');
        $synthetic=!is_file($file);
        if ($synthetic) {
            $file=tempnam(sys_get_temp_dir(),'hd-xlsx-');
            $sheet=new \PhpOffice\PhpSpreadsheet\Spreadsheet;
            $sheet->getActiveSheet()->setTitle('Diario')
                ->fromArray([['ID asiento','Fecha','Código cuenta','Concepto','Debe USD','Haber USD','ID movimiento','Evidencia'],[null,null,null,null,null,null,null,null,'=SUM(1,2)']],null,'A4');
            $sheet->createSheet()->setTitle('Evidencias')
                ->fromArray([['ID dato','Dato','Fuente actual','Naturaleza','Soporte por reunir 1','Soporte por reunir 2','Estado','ID y fecha del soporte recibido'],
                    ['TEST','Tasa','Documento sintético','Pendiente','Cotización','Registro','Pendiente',null]],null,'A4');
            (new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($sheet))->setPreCalculateFormulas(false)->save($file);
            $sheet->disconnectWorksheets();
        }
        $case = (new DatabaseSeeder)->prepare('real', 'Expediente real');
        $period = $case->periods()->create(['starts_on' => '2026-11-01', 'ends_on' => '2026-11-30']);
        $service = app(ImportarLibro::class);
        $user = User::factory()->create();
        DB::table('memberships')->insert(['case_id' => $case->id, 'user_id' => $user->id, 'role' => 'accounting']);
        $this->actingAs($user);
        $workbook = new UploadedFile($file, 'original.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);
        try {
            $rows = $service->read($workbook, 'Diario');
            $this->post(route('imports.preview', [$case, $period]), ['file' => $workbook, 'sheet' => 'Diario'])->assertRedirect();
        }
        finally { if ($synthetic) unlink($file); }
        $preview = $service->inspect($case, $period, $rows);
        $this->assertSame([], $preview['entries']);
        $this->assertSame([], $preview['movements']);
        $this->assertSame([],$preview['errors']);
        $this->assertNotEmpty($preview['pending']);

        $batch = ImportBatch::sole();
        $this->post(route('imports.confirm', [$case, $period, $batch]))->assertRedirect()
            ->assertSessionHas('status', 'Importación confirmada. Se registraron datos pendientes de respaldo.');
        $this->assertDatabaseCount('entries', 0);
        $this->assertDatabaseCount('movements', 0);
    }
}
