<?php

namespace Tests\Feature;

use App\Models\CaseFile;
use App\Models\DailyOperation;
use App\Services\Contabilidad\Libro;
use Database\Seeders\DemoOperativoSeeder;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class DemoOperativoTest extends TestCase
{
    use RefreshDatabase;

    public function test_mes_operativo_se_instala_cierra_y_repite_sin_lotes(): void
    {
        config(['happyday.demo_password' => 'HappyDay-2026!']);
        Storage::fake('local');
        $this->seed(DemoSeeder::class);
        $this->seed(DemoOperativoSeeder::class);

        $demo = CaseFile::where('scope', 'demo')->firstOrFail();
        $control = $demo->periods()->whereDate('starts_on', '2026-09-01')->firstOrFail();
        $month = $demo->periods()->whereDate('starts_on', '2026-10-01')->firstOrFail();
        $this->assertSame('closed', $control->status);
        $this->assertSame('closed', $month->status);
        $this->assertSame(2, $month->reconciliations()->count());
        $this->assertSame(0, $demo->batches()->count());

        $sales = $demo->movements()->where('period_id', $month->id)->where('type', 'sale');
        $this->assertEquals('13500.00', $sales->sum('amount'));
        $this->assertSame(30, $sales->distinct()->count('occurred_on'));
        $bill = DailyOperation::where('case_id', $demo->id)->where('party', 'Proveedor de práctica B')
            ->where('kind', 'purchase')->firstOrFail();
        $this->assertSame('380.00', $bill->balance());
        $this->assertSame('0.00', app(Libro::class)->worksheet($demo, $month)['difference']);

        $total = $month->entries()->count();
        $this->seed(DemoOperativoSeeder::class);
        $this->assertSame($total, $month->entries()->count());
    }
}
