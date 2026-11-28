<?php

namespace App\Services;

use App\Models\Store;
use Illuminate\Support\Collection;

class StoreAnalyzer
{
    /**
     * @param  Collection<int, \App\Models\TripItem>  $items  relasi trip.store dan product.category harus dimuat
     * @return array{categories: Collection, overall: Collection, savings: float, spend: float, products: int}
     */
    public function analyze(Collection $items): array
    {
        $categories = [];
        $overall = [];
        $savings = 0.0;
        $spend = 0.0;
        $products = 0;

        foreach ($items->groupBy('product_id') as $productItems) {
            $byStore = $productItems->groupBy(fn ($i) => $i->trip->store_id);

            // Perbandingan baru bermakna kalau produk dibeli di minimal 2 toko
            if ($byStore->count() < 2) {
                continue;
            }

            $avgs = $byStore->map(fn (Collection $g) => (float) $g->avg('unit_price'));
            $best = (float) $avgs->min();

            if ($best <= 0) {
                continue;
            }

            $bestStoreId = (int) $avgs->sort()->keys()->first();
            $product = $productItems->first()->product;
            $multiplier = $product->dimension->standardMultiplier();
            $cid = $product->category_id;

            $productSavings = 0.0;
            foreach ($productItems as $item) {
                $atBest = $best * (float) $item->base_quantity / $multiplier;
                $productSavings += max(0.0, (float) $item->total_price - $atBest);
            }
            $productSpend = (float) $productItems->sum('total_price');

            $categories[$cid] ??= [
                'category' => $product->category,
                'stores' => [],
                'products' => [],
                'savings' => 0.0,
                'spend' => 0.0,
            ];

            $categories[$cid]['products'][] = [
                'product' => $product,
                'best_store' => $byStore[$bestStoreId]->first()->trip->store,
                'best_avg' => $best,
                'max_gap_pct' => ((float) $avgs->max() / $best - 1) * 100,
                'stores' => $byStore->count(),
                'savings' => $productSavings,
            ];
            $categories[$cid]['savings'] += $productSavings;
            $categories[$cid]['spend'] += $productSpend;

            foreach ($byStore as $storeId => $group) {
                $store = $group->first()->trip->store;
                $weight = (float) $group->sum('total_price');
                $index = $avgs[$storeId] / $best;
                $isBest = (int) $storeId === $bestStoreId;

                $this->add($categories[$cid]['stores'], $store, $weight, $index, $group->count(), $isBest);
                $this->add($overall, $store, $weight, $index, $group->count(), $isBest);
            }

            $savings += $productSavings;
            $spend += $productSpend;
            $products++;
        }

        return [
            'categories' => collect($categories)
                ->map(function (array $c) {
                    $c['stores'] = $this->rank($c['stores']);
                    $c['products'] = collect($c['products'])->sortByDesc('savings')->values();

                    return $c;
                })
                ->sortByDesc('savings')
                ->values(),
            'overall' => $this->rank($overall),
            'savings' => $savings,
            'spend' => $spend,
            'products' => $products,
        ];
    }

    private function add(array &$bucket, Store $store, float $weight, float $index, int $purchases, bool $isBest): void
    {
        $b = $bucket[$store->id] ?? [
            'store' => $store, 'wi' => 0.0, 'w' => 0.0,
            'purchases' => 0, 'best_count' => 0, 'products' => 0,
        ];

        $b['wi'] += $weight * $index;
        $b['w'] += $weight;
        $b['purchases'] += $purchases;
        $b['best_count'] += $isBest ? 1 : 0;
        $b['products']++;

        $bucket[$store->id] = $b;
    }

    private function rank(array $bucket): Collection
    {
        return collect($bucket)
            ->map(fn (array $b) => $b + ['score' => $b['w'] > 0 ? $b['wi'] / $b['w'] : 1.0])
            ->sort(fn ($a, $b) => [$a['score'], -$a['best_count']] <=> [$b['score'], -$b['best_count']])
            ->values()
            ->map(function (array $b) {
                $b['premium_pct'] = ($b['score'] - 1) * 100;

                return $b;
            });
    }
}