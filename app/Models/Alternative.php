<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Alternative extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['savings'=>'array','zero_baseline'=>'boolean','archived_at'=>'datetime'];
    }

    public function decision() { return $this->belongsTo(InvestmentDecision::class,'decision_id'); }

    public function checks()
    {
        return $this->hasMany(AlternativeCheck::class);
    }

    public function assets()
    {
        return $this->hasMany(Asset::class)->orderBy('id');
    }

    public function batch()
    {
        return $this->belongsTo(Batch::class);
    }

    public static function criteria(): array
    {
        return ['service' => 'Control de todas las etapas', 'capacity' => 'Capacidad útil bajo carga', 'power' => 'Espacio y alimentación eléctrica', 'people' => 'Responsable y tiempo por turno', 'cash' => 'Presupuesto y caja disponibles'];
    }

    public const LEDGER_COSTS = ['maintenance','supplies','work','annual_base_cost'];

    public static function fields(): array
    {
        return [
            'purchase_price'=>['Compra o reparación inicial','USD','Parte del desembolso inicial cuando se desglosa.'],
            'installation'=>['Instalación, montaje o transporte','USD','Parte del desembolso inicial cuando se desglosa.'],
            'initial_other'=>['Otros desembolsos iniciales','USD','Parte del desembolso inicial cuando se desglosa.'],
            'exit_tax_rule'=>['Tratamiento fiscal de retiro (0 sin impuesto, 1 grava ganancia)','0 / 1','Aplicación del impuesto al precio neto menos el valor fiscal.'],
            'fiscal_book_exit'=>['Valor fiscal en libros a la fecha de retiro','USD','Base para la ganancia fiscal de salida.'],
            'investment' => ['Inversión inicial completa', 'USD', 'VPN, TIR, CAUE y B/C desde el año cero.'],
            'benefit' => ['Ahorro anual por merma evitable', 'USD/año', 'Flujo, VPN, TIR y B/C. Requiere medición comparable o una estimación declarada.'],
            'energy_use' => ['Consumo incremental diario', 'kWh/día', 'Electricidad anual y flujo de caja.'],
            'days' => ['Días de operación', 'días/año', 'Electricidad anual.'],
            'tariff' => ['Tarifa incremental', 'USD/kWh', 'Electricidad anual, VPN y sensibilidad.'],
            'maintenance' => ['Mantenimiento y calibración', 'USD/año', 'Flujo neto, VPN, CAUE y B/C.'],
            'supplies' => ['Insumos recurrentes', 'USD/año', 'Flujo neto y CAUE.'],
            'work' => ['Tiempo de control como desembolso', 'USD/año', 'Flujo de caja y base gravable de la simulación.'],
            'opportunity' => ['Tiempo de control imputado', 'USD/año', 'Flujo económico y CAUE.'],
            'resale' => ['Precio esperado de salida', 'USD', 'Flujo terminal, VPN y B/C.'],
            'retirement' => ['Costo de retiro', 'USD', 'Rescate neto y flujo terminal.'],
            'working_capital' => ['Capital de trabajo incremental', 'USD', 'Desembolso inicial y VPN.'],
            'recovery' => ['Recuperación del capital de trabajo', 'USD', 'Flujo final y VPN.'],
            'asset_cost' => ['Costo capitalizable del activo', 'USD', 'Depreciación lineal y por dígitos, simulación fiscal.'],
            'book_residual' => ['Residual contable', 'USD', 'Base depreciable y saldo final de los cuadros.'],
            'life' => ['Vida contable', 'años', 'Cuotas de depreciación de ambos métodos.'],
            'fiscal_life' => ['Vida de depreciación fiscal', 'años', 'Base gravable y flujo después de impuestos.'],
            'annual_portions' => ['Porciones aptas comparables', 'porciones/año', 'Costo anual por porción bajo esta alternativa.'],
            'annual_base_cost' => ['Costo anual del proceso actual', 'USD/año', 'Costo por porción con costos incrementales y merma recuperada.'],
            'baseline_kg' => ['Kilogramos procesados en línea base', 'kg', 'Tasa de merma base para estimar el beneficio.'],
            'baseline_loss' => ['Merma evitable de línea base', 'kg', 'Tasa de merma base para estimar el beneficio.'],
            'pilot_kg' => ['Kilogramos procesados en piloto', 'kg', 'Tasa de merma del piloto para estimar el beneficio.'],
            'pilot_loss' => ['Merma equivalente del piloto', 'kg', 'Comparación antes y después del control.'],
            'annual_kg' => ['Volumen anual procesado', 'kg/año', 'Escala el ahorro medido a un año.'],
            'avoidable_kg_cost' => ['Costo evitable del producto descartado', 'USD/kg', 'Valoriza la merma evitada.'],
        ];
    }
}
