<?php

namespace Database\Seeders;

use App\Models\User;
use App\Services\Contabilidad\PublicarAsiento;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

class DemoSeeder extends Seeder
{
    public function run(): void
    {
        if (! \App\Support\BusinessWorkspace::technical()) {
            throw new \RuntimeException('Usa una base aislada de pruebas.');
        }
        $password = config('happyday.demo_password');
        if (! $password || strlen($password) < 12) {
            throw new RuntimeException('Define HAPPY_DAY_DEMO_PASSWORD con al menos 12 caracteres.');
        }
        DB::transaction(function () use ($password) {
            $case = (new DatabaseSeeder)->prepare('demo', 'Demostración Happy Day');
            $user = User::firstOrCreate(['email' => config('happyday.demo_email')], ['name' => 'Equipo de demostración', 'password' => Hash::make($password)]);
            foreach (['admin', 'accounting', 'engineering'] as $role) {
                DB::table('memberships')->insertOrIgnore(['case_id' => $case->id, 'user_id' => $user->id, 'role' => $role]);
            }
            if ($reviewPassword = config('happyday.demo_review_password')) {
                $reviewer = User::firstOrCreate(['email' => 'revision@happyday.local'], ['name' => 'Revisión de demostración', 'password' => Hash::make($reviewPassword)]);
                DB::table('memberships')->insertOrIgnore(['case_id' => $case->id, 'user_id' => $reviewer->id, 'role' => 'reviewer']);
            }

            $month = $case->periods()->firstOrCreate(['starts_on' => '2026-09-01'], ['ends_on' => '2026-09-30']);
            if ($month->entries()->exists()) {
                return;
            }
            $catalog = $case->accounts()->pluck('id', 'code');
            $paper = "Caso académico Happy Day, documento de demostración.\nControl 05: caja final USD 860, resultado USD 660 y activo USD 25,860.\n";
            $path = "evidence/{$case->id}/caso-control.txt";
            Storage::disk('local')->put($path, $paper);
            $source = $case->evidence()->firstOrCreate(['sha256' => hash('sha256', $paper)], [
                'user_id' => $user->id, 'title' => 'Caso de control académico', 'kind' => 'book', 'origin' => '05-control.md', 'locator' => 'Control contable del mes modelo',
                'document_date' => '2026-09-30', 'path' => $path, 'mime' => 'text/plain', 'restricted' => true,
            ]);
            $publisher = app(PublicarAsiento::class);
            foreach ([
                ['01', 'opening', 'other', 'Apertura modelo', [['1101', '200', '0'], ['1201', '25000', '0'], ['3101', '0', '25200']]],
                ['10', 'regular', 'sale', 'Ventas de contado del mes', [['1101', '13500', '0'], ['4101', '0', '13500']]],
                ['12', 'regular', 'purchase', 'Compra de inventario de contado', [['1104', '7150', '0'], ['1101', '0', '7150']]],
                ['23', 'regular', 'payroll', 'Nómina pagada del mes', [['5102', '3690', '0'], ['1101', '0', '3690']]],
                ['25', 'regular', 'expense', 'Gastos generales de contado', [['5103', '2000', '0'], ['1101', '0', '2000']]],
                ['30', 'adjustment', 'other', 'Ajuste por consumo de inventario', [['5101', '7150', '0'], ['1104', '0', '7150']]],
            ] as $index => [$day,$kind,$type,$description,$lines]) {
                $date = '2026-09-'.$day;
                $movement = $case->movements()->create(['period_id' => $month->id, 'evidence_id' => $source->id, 'reference' => 'DEMO-MES-'.($index + 1),
                    'type' => $type, 'occurred_on' => $date, 'description' => $description, 'amount' => array_sum(array_column($lines, 1))]);
                $entry = $case->entries()->create(['period_id' => $month->id, 'movement_id' => $movement->id, 'user_id' => $user->id, 'kind' => $kind, 'posted_on' => $date, 'description' => $description]);
                foreach ($lines as [$code,$debit,$credit]) {
                    $entry->lines()->create(['case_id' => $case->id, 'account_id' => $catalog[$code], 'debit' => $debit, 'credit' => $credit]);
                }
                $publisher->execute($case, $entry->id, 1, $user->id);
            }
            foreach (['1101' => '860', '1104' => '0'] as $code => $observed) {
                $month->reconciliations()->create(['case_id' => $case->id, 'account_id' => $catalog[$code], 'user_id' => $user->id, 'evidence_id' => $source->id, 'observed' => $observed, 'note' => 'Saldo del control académico.']);
            }
            $month->update(['status' => 'closed']);
            foreach (['opening' => 200, 'sales' => 13500, 'inventory' => 0, 'rate' => 12, 'tax' => 25] as $key => $value) {
                $datum = $case->inputs()->where('key', $key)->firstOrFail();
                $datum->update(['value' => $value, 'nature' => 'estimated', 'effective_on' => '2026-09-30', 'note' => 'Caso de control académico 05.']);
                $datum->evidence()->attach($source->id, ['case_id' => $case->id, 'confirms' => $datum->label]);
            }
        });
    }
}
