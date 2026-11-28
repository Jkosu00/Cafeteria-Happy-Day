<?php

namespace App\Services\Inversion;

class Indicadores
{
    public function factors(float $rate, int $years): array
    {
        if ($rate <= -1 || $years < 1) {
            throw new \InvalidArgumentException('La tasa debe superar −100 % y el horizonte ser positivo.');
        }
        $log = log1p($rate) * $years;
        $pf = exp(-$log);
        $pa = $rate === 0.0 ? $years : -expm1(-$log) / $rate;
        $fa = $rate === 0.0 ? $years : expm1($log) / $rate;

        return ['fp' => exp($log), 'pf' => $pf, 'pa' => $pa, 'ap' => 1 / $pa, 'fa' => $fa, 'af' => 1 / $fa];
    }

    public function calculate(array $rows, float $rate, int $years): array
    {
        $factors = $this->factors($rate, $years);
        $npv = $cost = $benefits = $salvage = 0.;
        foreach ($rows as $row) {
            $discount = $row['factor'];
            $npv += $row['net'] * $discount;
            $cost += $row['cost'] * $discount;
            $benefits += $row['benefits'] * $discount;
            $salvage += $row['salvage'] * $discount;
        }
        $irr = $this->irr(array_column($rows, 'net'));
        $annualCost = ($cost - $salvage) * $factors['ap'];

        return [
            'vpn' => $npv, 'tir' => $irr['rate'] === null ? null : 100 * $irr['rate'],
            'tir_status' => $irr['status'], 'tir_trace' => $irr, 'caue' => $annualCost,
            'bc' => $cost > 0 ? $benefits / $cost : null, 'annual_net' => $npv * $factors['ap'],
            'monthly_threshold' => $annualCost / 12, 'vp_cost' => $cost, 'vp_benefits' => $benefits, 'vp_salvage' => $salvage,
        ];
    }

    public function irr(array $flows): array
    {
        $signs = array_values(array_filter(array_map(fn ($x) => (float) $x <=> 0., $flows)));
        $changes = 0;
        for ($i = 1; $i < count($signs); $i++) {
            if ($signs[$i] !== $signs[$i - 1]) {
                $changes++;
            }
        }
        if ($changes !== 1 || $signs[0] !== -1) {
            return ['rate' => null, 'status' => match (true) {
                ! $signs => 'Indeterminada: flujos nulos',
                $changes === 0 => 'Sin TIR: flujos sin cambio de signo',
                default => 'TIR no concluyente: flujo no convencional',
            }];
        }
        $npv = static function (float $rate) use ($flows): float {
            $q = 1 + $rate;
            $value = 0.;
            for ($i = count($flows) - 1; $i >= 0; $i--) {
                $value = (float) $flows[$i] + $value / $q;
            }

            return $value;
        };
        $low = -.99;
        $high = 1.;
        while ($npv($low) < 0 && $low > -.99999999) {
            $low = -1 + (1 + $low) / 10;
        }
        while ($npv($high) > 0 && $high < 100000000) {
            $high = 2 * $high + 1;
        }
        if ($npv($low) < 0 || $npv($high) > 0) {
            return ['rate' => null, 'status' => 'Sin TIR en el intervalo explorado'];
        }
        $limit = [$low, $high];
        for ($iterations = 1; $iterations <= 180; $iterations++) {
            $mid = ($low + $high) / 2;
            $residual = $npv($mid);
            if (abs($residual) < 1e-7 && $high - $low < 1e-11) {
                break;
            }
            if ($residual > 0) {
                $low = $mid;
            } else {
                $high = $mid;
            }
        }
        if (abs($mid) < 1e-10) {
            $mid = 0.;
        }

        return ['rate' => $mid, 'status' => 'Calculada por bisección', 'interval' => $limit, 'iterations' => min(180, $iterations), 'residual' => $npv($mid)];
    }
}
