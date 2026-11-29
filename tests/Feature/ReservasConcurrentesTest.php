<?php

namespace Tests\Feature;

use App\Models\CaseFile;
use App\Models\User;
use App\Services\Operacion\PedidosClientes;
use Database\Seeders\DemoSeeder;
use Database\Seeders\MostradorDemoSeeder;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class ReservasConcurrentesTest extends TestCase
{
    use DatabaseMigrations;

    public function test_dos_conexiones_solo_asignan_el_ultimo_saldo_a_un_pedido(): void
    {
        config(['happyday.demo_password'=>'HappyDay-2026!']);
        $this->seed(DemoSeeder::class);
        $this->seed(MostradorDemoSeeder::class);
        $case = CaseFile::where('scope','demo')->firstOrFail();
        $actor = User::where('email',config('happyday.demo_email'))->value('id');
        $item = DB::table('stock_items')->where('case_id',$case->id)->where('sku','BEB')->value('id');
        $lots = DB::table('stock_lots')->where('item_id',$item);
        $lots->update(['quantity'=>0]);
        (clone $lots)->where('id',(clone $lots)->min('id'))->update(['quantity'=>1,'expires_on'=>null,'received_on'=>today()]);
        $orders = [];
        foreach ([1,2] as $attempt) {
            $orders[] = app(PedidosClientes::class)->create($case,$actor,['key'=>(string)Str::uuid(),
                'lines'=>[['item'=>$item,'quantity'=>'1']]]);
        }
        $script = <<<'PHP'
        require 'vendor/autoload.php';
        $app = require 'bootstrap/app.php';
        $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
        if (!str_ends_with(DB::connection()->getDatabaseName(),'_test')) exit(3);
        DB::statement("SET application_name = 'phase3_reservation_test'");
        try {
            app(App\Services\Operacion\PedidosClientes::class)->transition(
                App\Models\CaseFile::findOrFail($argv[1]), (int)$argv[2], (int)$argv[3], 'confirmed');
            echo 'reserved';
        } catch (Illuminate\Validation\ValidationException $e) {
            echo isset($e->errors()['stock']) ? 'insufficient' : 'unexpected';
        }
        PHP;
        $workers = [];
        DB::beginTransaction();
        try {
            CaseFile::query()->lockForUpdate()->findOrFail($case->id);
            foreach ($orders as $id) {
                $worker = new Process([PHP_BINARY,'-r',$script,(string)$case->id,(string)$actor,(string)$id],base_path());
                $worker->start();
                $workers[] = $worker;
            }
            $deadline = microtime(true)+10;
            do {
                usleep(30000);
                DB::select('SELECT pg_stat_clear_snapshot()');
                $waiting = DB::table('pg_stat_activity')->where('application_name','phase3_reservation_test')->where('wait_event_type','Lock')->count();
            } while ($waiting < 2 && microtime(true)<$deadline);
        } finally {
            DB::rollBack();
        }
        $results = [];
        foreach ($workers as $worker) {
            $this->assertSame(0,$worker->wait(),$worker->getErrorOutput());
            $results[] = trim($worker->getOutput());
        }
        $this->assertSame(2,$waiting);
        $this->assertEqualsCanonicalizing(['reserved','insufficient'],$results);
        $this->assertDatabaseCount('order_reservations',1);
        $this->assertEquals(1,$lots->sum('quantity'));
    }
}
