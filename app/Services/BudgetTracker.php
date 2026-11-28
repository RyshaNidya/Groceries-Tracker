<?php

namespace App\Services;

use App\Models\Budget;
use Illuminate\Support\Collection;

class BudgetTracker
{
    /** @param Collection<int, \App\Models\TripItem> $items item pada periode yang dinilai, relasi product harus dimuat */
    public function status(Collection $items): Collection
    {
        $total = (int) $items->sum('total_price');
        $byCategory = $items
            ->groupBy(fn ($i) => $i->product->category_id)
            ->map(fn ($g) => (int) $g->sum('total_price'));

        return Budget::with('category')->get()
            ->map(function (Budget $b) use ($total, $byCategory) {
                $isTotal = $b->category_id === null;
                $spent = $isTotal ? $total : (int) ($byCategory[$b->category_id] ?? 0);
                $budget = (int) $b->amount;

                return [
                    'label' => $isTotal ? 'Total bulanan' : $b->category->name,
                    'is_total' => $isTotal,
                    'budget' => $budget,
                    'spent' => $spent,
                    'remaining' => $budget - $spent,
                    'pct' => $budget > 0 ? $spent / $budget * 100 : 0,
                    'level' => $this->level($budget, $spent),
                ];
            })
            ->sort(fn ($a, $b) => [$b['is_total'], $b['pct']] <=> [$a['is_total'], $a['pct']])
            ->values();
    }

    public function level(int $budget, int $spent): string
    {
        if ($spent > $budget) {
            return 'over';
        }

        return $budget > 0 && $spent / $budget >= 0.8 ? 'warning' : 'ok';
    }
}