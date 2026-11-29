<?php

use App\Support\BusinessWorkspace;
use Database\Seeders\DemoInversionSeeder;
use Database\Seeders\DemoProduccionSeeder;
use Database\Seeders\DemoOperativoSeeder;
use Database\Seeders\DemoSeeder;
use Database\Seeders\MostradorDemoSeeder;
use App\Services\Operacion\FacturacionAcademica;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schedule;

Artisan::command('happyday:demo {--historico}', function () {
    if (! BusinessWorkspace::technical()) {
        $this->error('Usa una base aislada de pruebas.');
        return 1;
    }
    $seeders=[DemoSeeder::class];
    if ($this->option('historico')) $seeders[]=DemoProduccionSeeder::class;
    $seeders=[...$seeders,DemoOperativoSeeder::class,DemoInversionSeeder::class];
    foreach ($seeders as $seeder) {
        $this->call('db:seed', ['--class' => $seeder, '--force' => true]);
    }
})->purpose('Precargar los controles académicos en el expediente de demostración');

Artisan::command('happyday:mostrador-demo', function () {
    if (! BusinessWorkspace::technical()) {
        $this->error('Usa una base aislada de pruebas.');
        return 1;
    }
    $this->call('db:seed',['--class'=>MostradorDemoSeeder::class,'--force'=>true]);
})->purpose('Preparar una caja y catálogo sintéticos para practicar');

Artisan::command('happyday:simular-pendientes', function () {
    $simulator=app(FacturacionAcademica::class);
    $pending=DB::table('academic_documents')->where('status','pending')->orderBy('id')->pluck('id');
    foreach($pending as $id) $simulator->process($id);
    $this->info('Comprobantes académicos revisados: '.$pending->count());
})->purpose('Recuperar comprobantes académicos pendientes después de reiniciar');

Schedule::command('happyday:simular-pendientes')->everyMinute()->withoutOverlapping();

Schedule::call(fn () => app(\App\Services\Operacion\PedidosClientes::class)->expire())
    ->name('vencer-reservas-pedidos')->everyMinute()->withoutOverlapping();
