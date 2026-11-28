<?php

namespace Database\Seeders;

use App\Services\Inversion\OpcionesInversion;
use App\Models\CaseFile;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Artisan;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->prepare('real', 'Expediente real');
        if (config('happyday.operator_email') && config('happyday.operator_password')) {
            Artisan::call('happyday:operator', ['email' => config('happyday.operator_email')], outputBuffer: $this->command?->getOutput());
        }
    }

    public function prepare(string $scope, string $name): CaseFile
    {
        $case = CaseFile::firstOrCreate(['scope' => $scope], [
            'name' => $name, 'company' => 'Cafetería Happy Day', 'activity' => 'Servicios de alimentación · Jocoro, Morazán',
            'process' => 'El diagnóstico de GEM describe cuadernos de ingresos y egresos con revisión semanal. Los saldos y soportes directos del periodo de estudio se registran cuando el equipo los verifica.',
            'decision' => '¿El control medido del proceso del pollo se puede realizar con el congelador actual o se justifica invertir en capacidad dedicada?',
        ]);
        foreach ([
            '1101' => ['Caja', 'asset'], '1102' => ['Bancos', 'asset'], '1103' => ['Clientes', 'asset'], '1104' => ['Inventarios', 'asset'],
            '1105' => ['Producción en proceso', 'asset'], '1106' => ['Productos terminados', 'asset'], '1107' => ['Anticipos', 'asset'], '1108' => ['Impuestos recuperables', 'asset'],
            '1109' => ['Tarjetas por liquidar','asset'], '1201' => ['Equipo', 'asset'], '1202' => ['Depreciación acumulada', 'asset'],
            '2101' => ['Proveedores', 'liability'], '2102' => ['Obligaciones', 'liability'], '2103' => ['Impuestos por pagar', 'liability'], '2104'=>['Préstamos financieros','liability'], '2105'=>['Recepciones pendientes de facturar','liability'],
            '3101' => ['Capital', 'equity'], '3102' => ['Retiros', 'equity'], '4101' => ['Ventas', 'income'],
            '5101' => ['Costo de ventas', 'expense'], '5102' => ['Remuneraciones', 'expense'], '5103' => ['Servicios y alquiler', 'expense'],
            '5104' => ['Otros gastos', 'expense'], '5105' => ['Depreciación', 'expense'], '5106' => ['Pérdida anormal', 'expense'], '5107'=>['Comisiones de adquirente','expense'],
        ] as $code => [$account,$group]) {
            $case->accounts()->firstOrCreate(['code' => (string) $code], ['name' => $account, 'group' => $group]);
        }
        foreach ([
            'opening' => ['Caja inicial respaldada', 'USD', 'Apertura, cuenta T de caja y flujo de efectivo.'],
            'sales' => ['Ventas del periodo', 'USD', 'Estado de resultados, margen de contribución y punto de equilibrio.'],
            'inventory' => ['Inventario final observado', 'USD', 'Consumo de materiales, costo de ventas y conciliación de existencias.'],
            'liquidity' => ['Caja disponible para invertir', 'USD', 'Factibilidad del desembolso sin comprometer obligaciones operativas.'],
            'rate' => ['TMAR efectiva anual del negocio', '% anual', 'Descuento de flujos, VPN, CAUE y decisión por valor presente.'],
            'tax' => ['Tasa de impuesto para simulación', '%', 'Flujo después de impuesto. Documenta la política revisada por contabilidad.'],
            'capacity' => ['Carga útil del congelador actual', 'kg', 'Determina si C atiende el volumen requerido.'],
            'avoidable' => ['Merma atribuible al almacenamiento', 'kg', 'Beneficio justificable por capacidad adicional.'],
        ] as $key => [$label,$unit,$dependency]) {
            $case->inputs()->firstOrCreate(compact('key'), compact('label', 'unit', 'dependency'));
        }
        $options=app(OpcionesInversion::class);
        $decision=$options->initial($case);
        foreach ([
            'R' => ['Continuar', 'Recursos y prácticas existentes. Referencia incremental.', 0],
            'C' => ['Control con equipo actual', 'Medición, manejo, protección y bitácora con el congelador existente.', 138.95],
            'A' => ['Control + GF230', 'Mismo control más congelador dedicado GF230.', 557.95],
            'B' => ['Control + GF300', 'Mismo control más congelador dedicado GF300.', 707.95],
        ] as $code => [$title,$package,$budget]) {
            $alternative=$case->alternatives()->firstOrCreate(compact('code'),[
                'name'=>$title,'package'=>$package,'reference_budget'=>$budget,'decision_id'=>$decision->id,'zero_baseline'=>$code==='R',
            ]);
            $options->fields($case,$alternative);
        }

        if (!$decision->reference_code) $decision->update(['reference_code'=>'R']);
        return $case;
    }
}
