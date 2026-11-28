<?php

use App\Models\TripItem;
use App\Services\StoreAnalyzer;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Analisis Toko')] class extends Component {
    public string $period = '6';
    public bool $excludePromo = false;

    #[Computed]
    public function result(): array
    {
        $items = TripItem::with(['trip.store', 'product.category'])
            ->when($this->excludePromo, fn ($q) => $q->where('is_promo', false))
            ->when($this->period !== 'all', function ($q) {
                $from = now()->subMonths((int) $this->period)->toDateString();
                $q->whereHas('trip', fn ($t) => $t->where('shopped_at', '>=', $from));
            })
            ->get();

        return app(StoreAnalyzer::class)->analyze($items);
    }
};
?>

@php
    $r = $this->result;
    $rupiah = fn ($v) => \App\Support\Fmt::rupiah($v);
    $premium = fn ($pct) => $pct < 0.5 ? 'Termurah' : '+'.number_format($pct, 0).'%';
@endphp

<div class="mx-auto w-full max-w-3xl space-y-6">
    <div>
        <flux:heading size="xl">Analisis toko</flux:heading>
        <div class="text-sm text-zinc-500">
            Hanya produk yang pernah dibeli di minimal 2 toko yang dibandingkan.
            "+10%" berarti rata-rata 10% lebih mahal dari harga termurah untuk produk-produk itu.
        </div>
    </div>

    <div class="grid gap-3 sm:grid-cols-2">
        <flux:select wire:model.live="period" label="Periode">
            <option value="3">3 bulan terakhir</option>
            <option value="6">6 bulan terakhir</option>
            <option value="12">12 bulan terakhir</option>
            <option value="all">Semua</option>
        </flux:select>
        <div class="flex items-end pb-2">
            <flux:switch wire:model.live="excludePromo" label="Abaikan harga promo" />
        </div>
    </div>

    @if ($r['products'] === 0)
        <div class="rounded-xl border border-zinc-200 px-4 py-8 text-center text-zinc-500 dark:border-zinc-700">
            Belum ada produk yang dibeli di 2 toko atau lebih pada periode ini.
            Beli produk yang sama di toko berbeda, lalu kembali ke sini.
        </div>
    @else
        {{-- Ringkasan --}}
        <div class="grid grid-cols-2 gap-3">
            <div class="rounded-xl border border-green-200 bg-green-50 p-4 dark:border-green-900 dark:bg-green-950">
                <div class="text-sm text-green-800 dark:text-green-200">Estimasi hemat</div>
                <div class="text-xl font-semibold text-green-900 dark:text-green-100">≈ {{ $rupiah($r['savings']) }}</div>
                @if ($r['spend'] > 0)
                    <div class="text-xs text-green-800 dark:text-green-200">
                        {{ number_format($r['savings'] / $r['spend'] * 100, 0) }}% dari {{ $rupiah($r['spend']) }} yang kamu belanjakan untuk produk ini
                    </div>
                @endif
            </div>
            <div class="rounded-xl border border-zinc-200 p-4 dark:border-zinc-700">
                <div class="text-sm text-zinc-500">Produk dibandingkan</div>
                <div class="text-xl font-semibold">{{ $r['products'] }}</div>
                <div class="text-xs text-zinc-500">di {{ $r['overall']->count() }} toko</div>
            </div>
        </div>
        <div class="text-xs text-zinc-500">
            Estimasi hemat mengasumsikan barang selalu tersedia di toko termurah dengan harga rata-ratanya,
            dan belum menghitung ongkos atau waktu perjalanan.
        </div>

        {{-- Keseluruhan --}}
        <div class="space-y-2">
            <flux:heading size="lg">Peringkat keseluruhan</flux:heading>
            <div class="divide-y divide-zinc-200 rounded-xl border border-zinc-200 dark:divide-zinc-700 dark:border-zinc-700">
                @foreach ($r['overall'] as $row)
                    <div wire:key="ov-{{ $row['store']->id }}" class="flex items-center justify-between gap-3 px-4 py-3">
                        <div>
                            <div class="font-medium">
                                {{ $loop->iteration }}. {{ $row['store']->full_name }}
                                @if ($loop->first && $r['overall']->count() > 1)
                                    <flux:badge size="sm" color="green">Terbaik</flux:badge>
                                @endif
                            </div>
                            <div class="text-sm text-zinc-500">
                                {{ $row['products'] }} produk · {{ $row['purchases'] }}x beli · termurah di {{ $row['best_count'] }} produk
                            </div>
                        </div>
                        <div class="font-semibold">{{ $premium($row['premium_pct']) }}</div>
                    </div>
                @endforeach
            </div>
        </div>

        {{-- Per kategori --}}
        <div class="space-y-2">
            <flux:heading size="lg">Per kategori</flux:heading>

            @foreach ($r['categories'] as $cat)
                <div wire:key="cat-{{ $cat['category']->id }}" class="space-y-3 rounded-xl border border-zinc-200 p-4 dark:border-zinc-700">
                    <div class="flex items-start justify-between gap-3">
                        <div class="font-semibold">{{ $cat['category']->name }}</div>
                        @if ($cat['savings'] >= 1)
                            <div class="text-sm text-green-700 dark:text-green-400">hemat ≈ {{ $rupiah($cat['savings']) }}</div>
                        @endif
                    </div>

                    <div class="divide-y divide-zinc-200 dark:divide-zinc-700">
                        @foreach ($cat['stores'] as $row)
                            <div wire:key="cs-{{ $cat['category']->id }}-{{ $row['store']->id }}" class="flex items-center justify-between gap-3 py-2">
                                <div>
                                    <div class="font-medium">
                                        {{ $row['store']->full_name }}
                                        @if ($loop->first)
                                            <flux:badge size="sm" color="green">Terbaik</flux:badge>
                                        @endif
                                    </div>
                                    <div class="text-sm text-zinc-500">{{ $row['products'] }} produk · {{ $row['purchases'] }}x beli</div>
                                </div>
                                <div class="font-semibold">{{ $premium($row['premium_pct']) }}</div>
                            </div>
                        @endforeach
                    </div>

                    <details class="text-sm">
                        <summary class="cursor-pointer text-zinc-600 dark:text-zinc-300">Toko termurah per produk ({{ $cat['products']->count() }})</summary>
                        <div class="mt-2 divide-y divide-zinc-200 dark:divide-zinc-700">
                            @foreach ($cat['products'] as $p)
                                <div wire:key="cp-{{ $p['product']->id }}" class="flex items-start justify-between gap-3 py-2">
                                    <div>
                                        <a href="{{ route('prices.show', $p['product']) }}" wire:navigate class="font-medium hover:underline">{{ $p['product']->name }}</a>
                                        <div class="text-zinc-500">
                                            {{ $p['best_store']->full_name }} · {{ $rupiah($p['best_avg']) }}/{{ $p['product']->dimension->standardLabel() }}
                                        </div>
                                    </div>
                                    <div class="text-right text-zinc-500">
                                        toko termahal +{{ number_format($p['max_gap_pct'], 0) }}%
                                        @if ($p['savings'] >= 1)
                                            <div class="text-green-700 dark:text-green-400">hemat ≈ {{ $rupiah($p['savings']) }}</div>
                                        @endif
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    </details>
                </div>
            @endforeach
        </div>
    @endif
</div>