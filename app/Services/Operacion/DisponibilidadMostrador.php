<?php

namespace App\Services\Operacion;

use App\Models\CaseFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class DisponibilidadMostrador
{
    public function __construct(private Kardex $stock) {}

    public function catalog(CaseFile $case): Collection
    {
        return DB::table('stock_items')->where('case_id', $case->id)->get()->keyBy('id');
    }

    public function requirements(object $item, Collection $catalog): array
    {
        $components = $item->components
            ? json_decode($item->components, true, 512, JSON_THROW_ON_ERROR)
            : [['item' => $item->id, 'quantity' => '1']];
        $tracked = [];
        $periodic = false;
        $valid = (bool) $components;
        foreach ($components as $component) {
            $id = (int) $component['item'];
            $part = $catalog->get($id);
            $factor = (string) $component['quantity'];
            if (!$part || !$part->active || ($id !== $item->id && $part->components)
                || ($id === $item->id && $item->components) || bccomp($factor, '0', 4) <= 0) {
                $valid = false;
                continue;
            }
            if ($part->policy === 'tracked') {
                $tracked[$id] = bcadd($tracked[$id] ?? '0', $factor, 4);
            }
            $periodic = $periodic || $part->policy === 'periodic';
        }

        return compact('components', 'tracked', 'periodic', 'valid');
    }

    public function forDisplay(CaseFile $case, Collection $items, Collection $catalog, string $date): Collection
    {
        $requirements = $items->mapWithKeys(fn ($item) => [$item->id => $this->requirements($item, $catalog)]);
        $ids = $requirements->flatMap(fn ($item) => array_keys($item['tracked']))->unique()->all();
        $balances = DB::query()->fromSub($this->stock->freeLots($case, null, $date), 'free_lots')
            ->whereIn('item_id', $ids)->groupBy('item_id')->selectRaw('item_id, SUM(free_quantity) AS available')
            ->pluck('available', 'item_id');

        return $requirements->map(function (array $item) use ($balances) {
            $available = null;
            $item['balances'] = [];
            foreach ($item['tracked'] as $id => $factor) {
                $item['balances'][$id] = (string) $balances->get($id, '0');
                $limit = bcdiv($item['balances'][$id], $factor, 4);
                $available = $available === null || bccomp($limit, $available, 4) < 0 ? $limit : $available;
            }
            $item['available'] = $item['valid'] ? $available : '0.0000';

            return $item;
        });
    }

    public function consumption(string $quantity, string $factor): string
    {
        $exact = bcmul($quantity, $factor, 8);
        $rounded = bcadd($exact, '0', 4);

        return bccomp($exact, $rounded, 8) > 0 ? bcadd($rounded, '0.0001', 4) : $rounded;
    }
}
