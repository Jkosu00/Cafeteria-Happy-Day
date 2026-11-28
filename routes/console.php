<?php

use App\Models\CaseFile;
use App\Models\User;
use Database\Seeders\DemoInversionSeeder;
use Database\Seeders\DemoProduccionSeeder;
use Database\Seeders\DemoOperativoSeeder;
use Database\Seeders\DemoSeeder;
use Database\Seeders\MostradorDemoSeeder;
use App\Services\Operacion\FacturacionAcademica;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\Schedule;

Artisan::command('happyday:operator {email}', function (string $email) {
    $data = Validator::make(['email' => mb_strtolower($email), 'password' => config('happyday.operator_password') ?? $this->secret('Contraseña local (mínimo 12 caracteres)')], [
        'email' => 'required|email|max:180', 'password' => 'required|string|min:12|max:128',
    ])->validate();
    DB::transaction(function () use ($data) {
        $user = User::firstOrCreate(['email' => $data['email']], ['name' => 'Equipo Happy Day', 'password' => Hash::make($data['password'])]);
        foreach (CaseFile::all() as $case) {
            foreach (['admin', 'accounting', 'engineering'] as $role) {
                DB::table('memberships')->insertOrIgnore(['case_id' => $case->id, 'user_id' => $user->id, 'role' => $role]);
            }
        }
    });
    $this->info('Cuenta de operación autorizada para los expedientes existentes.');
})->purpose('Autorizar una cuenta local de operación');

Artisan::command('happyday:demo {--historico}', function () {
    $seeders=[DemoSeeder::class];
    if ($this->option('historico')) $seeders[]=DemoProduccionSeeder::class;
    $seeders=[...$seeders,DemoOperativoSeeder::class,DemoInversionSeeder::class];
    foreach ($seeders as $seeder) {
        $this->call('db:seed', ['--class' => $seeder, '--force' => true]);
    }
})->purpose('Precargar los controles académicos en el expediente de demostración');

Artisan::command('happyday:mostrador-demo', function () {
    $this->call('db:seed',['--class'=>MostradorDemoSeeder::class,'--force'=>true]);
})->purpose('Preparar una caja y catálogo sintéticos para practicar');

Artisan::command('happyday:simular-pendientes', function () {
    $simulator=app(FacturacionAcademica::class);
    $pending=DB::table('academic_documents')->where('status','pending')->orderBy('id')->pluck('id');
    foreach($pending as $id) $simulator->process($id);
    $this->info('Comprobantes académicos revisados: '.$pending->count());
})->purpose('Recuperar comprobantes académicos pendientes después de reiniciar');

Schedule::command('happyday:simular-pendientes')->everyMinute()->withoutOverlapping();
