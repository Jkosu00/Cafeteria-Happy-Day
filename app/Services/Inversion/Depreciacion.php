<?php

namespace App\Services\Inversion;

class Depreciacion
{
    public function assets(array $items, int $years, string $method, bool $fiscal = false): ?array
    {
        $total = [];
        for ($year = 1; $year <= $years; $year++) {
            $total[$year] = ['year' => $year, 'opening' => 0., 'depreciation' => 0., 'accumulated' => 0., 'closing' => 0.];
        }
        $schedules = [];
        foreach ($items as $item) {
            if ($item['classification'] !== 'capital') {
                continue;
            }
            $life = $item[$fiscal ? 'fiscal_life' : 'life'] ?? null;
            if (! $life || $item['residual'] === null) {
                return null;
            }
            $rows = $this->table($item['cost'], $item['residual'], (int) $life, $years, $method);
            $schedules[] = ['name' => $item['name'], 'rows' => $rows];
            foreach ($rows as $year => $row) {
                foreach (['opening', 'depreciation', 'accumulated', 'closing'] as $field) {
                    $total[$year][$field] += $row[$field];
                }
            }
        }

        return ['total' => $total, 'schedules' => $schedules];
    }

    public function table(float $cost, float $residual, int $life, int $horizon, string $method): array
    {
        if ($horizon < 1 || $life < 1 || $cost < 0 || $residual < 0 || $residual > $cost || ! in_array($method, ['straight', 'digits'], true)) {
            throw new \InvalidArgumentException('Verifica costo, residual, vida útil y método de depreciación.');
        }
        $rows = [];
        $book = $cost;
        $base = $cost - $residual;
        for ($year = 1; $year <= $horizon; $year++) {
            $opening = $book;
            $unrounded = $method === 'straight' ? $base / $life : $base * ($life - $year + 1) / ($life * ($life + 1) / 2);
            $expense = match (true) {
                $year > $life => 0.,
                $year === $life => round($book - $residual, 2),
                default => max(0, min(round($unrounded, 2), round($book - $residual, 2))),
            };
            $book = round($book - $expense, 2);
            $rows[$year] = ['year' => $year, 'opening' => $opening, 'depreciation' => $expense, 'accumulated' => round($cost - $book, 2), 'closing' => $book];
        }

        return $rows;
    }
}
