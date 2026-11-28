<?php

namespace Database\Seeders;

use App\Models\CaseFile;
use App\Models\Recipe;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class DemoProduccionSeeder extends Seeder
{
    public function run(): void
    {
        if (! \App\Support\BusinessWorkspace::technical()) {
            throw new \RuntimeException('Usa una base aislada de pruebas.');
        }
        DB::transaction(function () {
            $case = CaseFile::where('scope', 'demo')->lockForUpdate()->firstOrFail();
            $period = $case->periods()->whereDate('starts_on', '2026-09-01')->firstOrFail();
            $evidence = $case->evidence()->where('origin', '05-control.md')->firstOrFail();
            $recipe = Recipe::firstOrCreate(['case_id' => $case->id, 'name' => 'Pollo preparado', 'version' => 1], [
                'standard_portion' => '1.75', 'instructions' => 'Costeo por proceso del lote modelo de 30 porciones. La ficha distingue MP, MOD, CIF aplicado y envase para llevar.',
            ]);
            $batch = $case->batches()->firstOrCreate(['code' => 'LOTE-DEMO-030'], [
                'period_id' => $period->id, 'evidence_id' => $evidence->id, 'recipe_id' => $recipe->id, 'made_on' => '2026-09-15', 'portions' => 30,
                'processed_kg' => '7.5', 'planned_controls' => [], 'note' => 'Caso académico. La composición de USD 52.50 proviene de 03-contabilidad.md.',
            ]);
            if ($batch->lines()->exists()) {
                return;
            }
            foreach ([
                ['mp', 'Materia prima del proceso', 'kg', '7.5', '5.00', true],
                ['mod', 'Horas directas de cocina', 'h', '2.8', '3.00', false],
                ['cif', 'CIF de fabricación aplicado', 'usd', '1', '4.50', false],
                ['package', 'Envase para llevar', 'u', '10', '0.21', true],
            ] as [$category,$concept,$unit,$quantity,$unitCost,$avoidable]) {
                $batch->lines()->create(['case_id' => $case->id, 'evidence_id' => $evidence->id, 'category' => $category, 'concept' => $concept, 'unit' => $unit,
                    'quantity' => $quantity, 'unit_cost' => $unitCost, 'standard_quantity' => $quantity, 'standard_price' => $unitCost, 'avoidable' => $avoidable]);
            }
        });
    }
}
