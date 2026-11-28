<?php

namespace App\Services;

use Illuminate\Support\Collection;

class ShoppingPlanner
{
    /**
     * @param  Collection<int, \App\Models\ShoppingItem>  $list  relasi product harus dimuat
     * @param  Collection<int, \App\Models\TripItem>  $tripItems  relasi trip.store harus dimuat
     * @param  array<int>|null  $allowedStoreIds  null = semua toko
     */
    public function plan(Collection $list, Collection $tripItems, ?array $allowedStoreIds = null): array
    {
        // Harga terakhir tiap produk di tiap toko
        $prices = $tripItems->groupBy('product_id')->map(function (Collection $items) use ($allowedStoreIds) {
            return $items
                ->groupBy(fn ($i) => $i->trip->store_id)
                ->filter(fn ($g, $storeId) => $allowedStoreIds === null || in_array((int) $storeId, $allowedStoreIds, true))
                ->map(function (Collection $g) {
                    $latest = $g->sort(fn ($a, $b) => [$a->trip->shopped_at->timestamp, $a->id] <=> [$b->trip->shopped_at->timestamp, $b->id])->last();

                    return [
                        'store' => $latest->trip->store,
                        'price' => (float) $latest->unit_price,
                        'date' => $latest->trip->shopped_at,
                    ];
                });
        });

        $rows = $list->map(function ($item) use ($prices) {
            $options = $prices->get($item->product_id, collect())
                ->sort(fn ($a, $b) => [$a['price'], $a['store']->id] <=> [$b['price'], $b['store']->id])
                ->values();
            $best = $options->first();

            return [
                'item' => $item,
                'options' => $options,
                'best' => $best,
                'cost' => $best ? (int) round((float) $item->quantity * $best['price']) : null,
            ];
        })->values();

        $priced = $rows->filter(fn ($r) => $r['best'])->values();
        $unpriced = $rows->reject(fn ($r) => $r['best'])->values();

        $byStore = $priced
            ->groupBy(fn ($r) => $r['best']['store']->id)
            ->map(fn (Collection $g) => [
                'store' => $g->first()['best']['store'],
                'rows' => $g->values(),
                'subtotal' => (int) $g->sum('cost'),
            ])
            ->sortByDesc('subtotal')
            ->values();

        // Pembanding: kalau semuanya dibeli di satu toko saja
        $stores = $prices->flatMap(fn ($opts) => $opts->pluck('store'))->unique('id')->values();

        $single = $stores->map(function ($store) use ($rows, $prices) {
            $covered = 0;
            $total = 0;
            $bestCovered = 0;

            foreach ($rows as $r) {
                $opt = $prices->get($r['item']->product_id)?->get($store->id);
                if (! $opt) {
                    continue;
                }
                $covered++;
                $total += (int) round((float) $r['item']->quantity * $opt['price']);
                $bestCovered += $r['cost'];
            }

            return [
                'store' => $store,
                'covered' => $covered,
                'missing' => $rows->count() - $covered,
                'total' => $total,
                'extra' => $total - $bestCovered,
            ];
        })
            ->sort(fn ($a, $b) => [$a['missing'], $a['total']] <=> [$b['missing'], $b['total']])
            ->values();

        return [
            'by_store' => $byStore,
            'unpriced' => $unpriced,
            'single' => $single,
            'total' => (int) $byStore->sum('subtotal'),
            'priced' => $priced->count(),
            'count' => $rows->count(),
        ];
    }
}