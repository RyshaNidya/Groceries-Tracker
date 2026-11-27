<?php

use App\Models\Category;
use App\Models\Product;
use App\Models\TripItem;
use App\Services\PriceAnalyzer;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Harga')] class extends Component {
    public string $search = '';
    public string $categoryId = '';

    #[Computed]
    public function categories()
    {
        return Category::orderBy('name')->get();
    }

    #[Computed]
    public function rows()
    {
        $products = Product::with('category')
            ->whereHas('tripItems')
            ->when($this->search !== '', fn ($q) => $q->where('name', 'like', '%'.$this->search.'%'))
            ->when($this->categoryId !== '', fn ($q) => $q->where('category_id', $this->categoryId))
            ->orderBy('name')
            ->get();

        $items = TripItem::with('trip.store')
            ->whereIn('product_id', $products->pluck('id'))
            ->get()
            ->groupBy('product_id');

        $analyzer = app(PriceAnalyzer::class);

        return $products->map(fn ($p) => [
            'product' => $p,
            'summary' => $analyzer->summarize($items->get($p->id, collect())),
        ]);
    }

    public function badge(?string $status): ?array
    {
        return match ($status) {
            'lowest' => ['Terendah', 'green'],
            'good' => ['Murah', 'green'],
            'high' => ['Mahal', 'red'],
            'normal' => ['Normal', 'zinc'],
            default => null,
        };
    }
};
?>

<div class="mx-auto w-full max-w-3xl space-y-6">
    <div>
        <flux:heading size="xl">Harga</flux:heading>
        <div class="text-sm text-zinc-500">
            Status membandingkan harga terakhir dengan rata-rata pembelianmu (muncul setelah minimal 3x beli).
        </div>
    </div>

    <div class="grid gap-3 sm:grid-cols-2">
        <flux:input wire:model.live.debounce.300ms="search" icon="magnifying-glass" placeholder="Cari produk..." />
        <flux:select wire:model.live="categoryId">
            <option value="">Semua kategori</option>
            @foreach ($this->categories as $category)
                <option value="{{ $category->id }}">{{ $category->name }}</option>
            @endforeach
        </flux:select>
    </div>

    <div class="divide-y divide-zinc-200 rounded-xl border border-zinc-200 dark:divide-zinc-700 dark:border-zinc-700">
        @forelse ($this->rows as $row)
            @php
                $p = $row['product'];
                $s = $row['summary'];
                $badge = $this->badge($s['status']);
                $label = $p->dimension->standardLabel();
            @endphp
            <a wire:key="pr-{{ $p->id }}" href="{{ route('prices.show', $p) }}" wire:navigate
               class="flex items-center justify-between gap-3 px-4 py-3 hover:bg-zinc-50 dark:hover:bg-zinc-800">
                <div>
                    <div class="font-medium">{{ $p->name }}</div>
                    <div class="text-sm text-zinc-500">
                        {{ $p->category->name }} · {{ $s['count'] }}x dibeli
                        · terendah {{ \App\Support\Fmt::rupiah($s['min']->unit_price) }}
                        · rata-rata {{ \App\Support\Fmt::rupiah($s['avg']) }}
                    </div>
                </div>
                <div class="text-right">
                    <div class="font-semibold">{{ \App\Support\Fmt::rupiah($s['last']->unit_price) }}/{{ $label }}</div>
                    @if ($badge)
                        <flux:badge size="sm" :color="$badge[1]">{{ $badge[0] }}</flux:badge>
                    @endif
                </div>
            </a>
        @empty
            <div class="px-4 py-8 text-center text-zinc-500">
                Belum ada produk yang dibeli. Catat belanja dulu, lalu datanya muncul di sini.
            </div>
        @endforelse
    </div>
</div>