<?php

namespace Database\Seeders;

use App\Models\CaseFile;
use App\Models\User;
use App\Services\Inversion\FlujoIncremental;
use App\Services\Inversion\GuardarCorrida;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class DemoInversionSeeder extends Seeder
{
    public function run(GuardarCorrida $service): void
    {
        if (! \App\Support\BusinessWorkspace::technical()) {
            throw new \RuntimeException('Usa una base aislada de pruebas.');
        }
        DB::transaction(function () use ($service) {
            $case = CaseFile::where('scope', 'demo')->lockForUpdate()->firstOrFail();
            $prior = $case->runs()->with('scenarioVersion')->orderBy('id')->get()
                ->filter(fn ($run) => $run->scenarioVersion->name === 'Caso base del dossier')->last();
            if ($prior) {
                if ($prior->engine_version !== FlujoIncremental::VERSION) {
                    $service->base($case, $prior->scenarioVersion->snapshot['settings'], $prior->user_id);
                }

                return;
            }
            if ($case->runs()->exists()) {
                return;
            }
            $actor = User::where('email', config('happyday.demo_email'))->firstOrFail()->id;
            $baseSource = $case->evidence()->where('origin', '05-control.md')->firstOrFail();
            $file = base_path('docs/plan/fuentes/Base_del_proyecto_Cafeteria_Happy_Day.pdf');
            $financeSource = $baseSource;
            if (is_file($file)) {
                $hash = hash_file('sha256', $file);
                $path = "evidence/{$case->id}/base-dossier.pdf";
                Storage::disk('local')->put($path, file_get_contents($file));
                $financeSource = $case->evidence()->firstOrCreate(['sha256' => $hash], [
                    'user_id' => $actor, 'title' => 'Base documental de Happy Day', 'kind' => 'book', 'origin' => 'Dossier económico académico',
                    'locator' => 'pp. 10–13', 'mime' => 'application/pdf', 'path' => $path, 'restricted' => true,
                ]);
            }
            $ab = ['energy_use' => 1.8, 'days' => 365, 'tariff' => 0.22, 'maintenance' => 60, 'supplies' => 48, 'work' => 0, 'opportunity' => 78,
                'retirement' => 0, 'working_capital' => 0, 'recovery' => 0, 'life' => 5, 'fiscal_life' => 5];
            foreach ([
                'C' => ['investment' => 138.95],
                'A' => ['investment' => 557.95, 'benefit' => 540, 'asset_cost' => 384, 'book_residual' => 55, 'resale' => 55] + $ab,
                'B' => ['investment' => 707.95, 'benefit' => 600, 'asset_cost' => 524, 'book_residual' => 75, 'resale' => 75, 'maintenance' => 72, 'energy_use' => 2.1] + $ab,
            ] as $code => $values) {
                foreach ($values as $field => $value) {
                    $input = $case->inputs()->where('key', "alt.$code.$field")->firstOrFail();
                    $input->update(['value' => $value, 'nature' => 'estimated', 'note' => $code === 'C' ?
                        'Subtotal orientativo USD 98.70 + USD 40.25, SGA tablas 34–35. Falta cotización completa.' : 'Supuesto del caso académico, control 05 y dossier pp. 10–13.']);
                    foreach ([$baseSource, $financeSource] as $source) {
                        $input->evidence()->syncWithoutDetaching([$source->id => ['case_id' => $case->id, 'confirms' => $input->label]]);
                    }
                }
            }
            if ($batch=$case->batches()->where('code','LOTE-DEMO-030')->first()) {
                $case->alternatives()->whereIn('code',['A','B','C'])->whereNull('batch_id')->update(['batch_id'=>$batch->id]);
            }
            $period = $case->periods()->whereDate('starts_on', '2026-09-01')->firstOrFail();
            $service->base($case, ['name' => 'Caso base del dossier', 'period_id' => $period->id, 'rate' => .12, 'years' => 5, 'tax_rate' => .25,
                'perspective' => 'economic', 'rate_basis' => 'real', 'entered_rate' => 12, 'demo_tax_convention' => true], $actor);
        });
    }
}
