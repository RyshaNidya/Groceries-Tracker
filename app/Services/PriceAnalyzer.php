<?php

namespace App\Services;

use App\Models\TripItem;
use Illuminate\Support\Collection;

class PriceAnalyzer
{
    /**
     * @param  Collection<int, TripItem>  $items  relasi trip harus sudah dimuat
     */
    public function summarize(Collection $items): ?array
    {
        if ($items->isEmpty()) {
            return null;
        }

        $last = $this->chronological($items)->last();
        $min = $items->sortBy('unit_price')->first();
        $max = $items->sortByDesc('unit_price')->first();
        $avg = (float) $items->avg('unit_price');
        $count = $items->count();

        return [
            'last' => $last,
            'min' => $min,
            'max' => $max,
            'avg' => $avg,
            'count' => $count,
            'status' => $this->status((float) $last->unit_price, (float) $min->unit_price, $avg, $count),
        ];
    }

    /** Ringkasan per toko, diurutkan dari rata-rata termurah. relasi trip.store harus dimuat. */
    public function byStore(Collection $items): Collection
    {
        $rows = $items
            ->groupBy(fn ($i) => $i->trip->store_id)
            ->map(function (Collection $group) {
                $last = $this->chronological($group)->last();

                return [
                    'store' => $last->trip->store,
                    'avg' => (float) $group->avg('unit_price'),
                    'min' => (float) $group->min('unit_price'),
                    'last' => $last,
                    'count' => $group->count(),
                ];
            })
            ->sortBy('avg')
            ->values();

        $best = $rows->first()['avg'] ?? null;

        return $rows->map(function (array $r) use ($best) {
            $r['diff_pct'] = ($best && $best > 0) ? (($r['avg'] - $best) / $best) * 100 : 0;

            return $r;
        });
    }

    public function status(float $last, float $min, float $avg, int $count): ?string
    {
        if ($count < 3) {
            return null;
        }
        if ($last <= $min) {
            return 'lowest';
        }
        if ($last > $avg * 1.10) {
            return 'high';
        }
        if ($last < $avg * 0.95) {
            return 'good';
        }

        return 'normal';
    }

    private function chronological(Collection $items): Collection
    {
        return $items->sort(fn ($a, $b) => [$a->trip->shopped_at->timestamp, $a->id] <=> [$b->trip->shopped_at->timestamp, $b->id]
        )->values();
    }
}