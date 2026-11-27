<?php

use App\Models\Product;
use App\Models\TripItem;
use App\Services\PriceAnalyzer;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Detail Harga')] class extends Component {
    public Product $product;
    public string $period = '12';
    public bool $excludePromo = false;

    public function mount(Product $product): void
    {
        $this->product = $product->load('category');
    }

    #[Computed]
    public function items()
    {
        return TripItem::with('trip.store')
            ->where('product_id', $this->product->id)
            ->when($this->excludePromo, fn ($q) => $q->where('is_promo', false))
            ->when($this->period !== 'all', function ($q) {
                $from = now()->subMonths((int) $this->period)->toDateString();
                $q->whereHas('trip', fn ($t) => $t->where('shopped_at', '>=', $from));
            })
            ->get();
    }

    #[Computed]
    public function summary(): ?array
    {
        return app(PriceAnalyzer::class)->summarize($this->items);
    }

    #[Computed]
    public function stores()
    {
        return app(PriceAnalyzer::class)->byStore($this->items);
    }

    #[Computed]
    public function datasets(): array
    {
        return $this->items
            ->groupBy(fn ($i) => $i->trip->store_id)
            ->map(fn ($group) => [
                'label' => $group->first()->trip->store->full_name,
                'data' => $group
                    ->sortBy(fn ($i) => $i->trip->shopped_at->timestamp)
                    ->map(fn ($i) => ['x' => $i->trip->shopped_at->timestamp * 1000, 'y' => $i->unit_price])
                    ->values()
                    ->all(),
            ])
            ->values()
            ->all();
    }

    #[Computed]
    public function history()
    {
        return $this->items
            ->sortByDesc(fn ($i) => [$i->trip->shopped_at->timestamp, $i->id])
            ->take(30);
    }

    public function badge(?string $status): ?array
    {
        return match ($status) {
            'lowest' => ['Harga terendah', 'green'],
            'good' => ['Di bawah rata-rata', 'green'],
            'high' => ['Di atas rata-rata', 'red'],
            'normal' => ['Normal', 'zinc'],
            default => null,
        };
    }
};
?>

@php
    $label = $product->dimension->standardLabel();
    $fmt = fn ($v) => \App\Support\Fmt::rupiah($v);
@endphp

<div class="mx-auto w-full max-w-3xl space-y-6">
    <div>
        <flux:button size="sm" variant="ghost" icon="arrow-left" :href="route('prices.index')" wire:navigate>Harga</flux:button>
        <flux:heading size="xl" class="mt-2">{{ $product->name }}</flux:heading>
        <div class="text-sm text-zinc-500">{{ $product->category->name }} · dibandingkan per {{ $label }}</div>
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

    @if (! $this->summary)
        <div class="rounded-xl border border-zinc-200 px-4 py-8 text-center text-zinc-500 dark:border-zinc-700">
            Tidak ada data pada periode/filter ini.
        </div>
    @else
        @php $s = $this->summary; $badge = $this->badge($s['status']); @endphp

        {{-- Ringkasan --}}
        <div class="grid grid-cols-2 gap-3">
            <div class="rounded-xl border border-zinc-200 p-4 dark:border-zinc-700">
                <div class="text-sm text-zinc-500">Terakhir</div>
                <div class="text-xl font-semibold">{{ $fmt($s['last']->unit_price) }}<span class="text-sm font-normal text-zinc-500">/{{ $label }}</span></div>
                @if ($badge)
                    <flux:badge size="sm" :color="$badge[1]">{{ $badge[0] }}</flux:badge>
                @endif
                <div class="mt-1 text-xs text-zinc-500">
                    {{ $s['last']->trip->shopped_at->translatedFormat('d M Y') }} · {{ $s['last']->trip->store->full_name }}
                </div>
            </div>
            <div class="rounded-xl border border-zinc-200 p-4 dark:border-zinc-700">
                <div class="text-sm text-zinc-500">Terendah</div>
                <div class="text-xl font-semibold">{{ $fmt($s['min']->unit_price) }}<span class="text-sm font-normal text-zinc-500">/{{ $label }}</span></div>
                <div class="mt-1 text-xs text-zinc-500">
                    {{ $s['min']->trip->shopped_at->translatedFormat('d M Y') }} · {{ $s['min']->trip->store->full_name }}
                </div>
            </div>
            <div class="rounded-xl border border-zinc-200 p-4 dark:border-zinc-700">
                <div class="text-sm text-zinc-500">Rata-rata ({{ $s['count'] }}x beli)</div>
                <div class="text-xl font-semibold">{{ $fmt($s['avg']) }}<span class="text-sm font-normal text-zinc-500">/{{ $label }}</span></div>
            </div>
            <div class="rounded-xl border border-zinc-200 p-4 dark:border-zinc-700">
                <div class="text-sm text-zinc-500">Tertinggi</div>
                <div class="text-xl font-semibold">{{ $fmt($s['max']->unit_price) }}<span class="text-sm font-normal text-zinc-500">/{{ $label }}</span></div>
                <div class="mt-1 text-xs text-zinc-500">
                    {{ $s['max']->trip->shopped_at->translatedFormat('d M Y') }} · {{ $s['max']->trip->store->full_name }}
                </div>
            </div>
        </div>

        {{-- Perbandingan toko --}}
        <div class="space-y-2">
            <flux:heading size="lg">Perbandingan toko</flux:heading>
            <div class="divide-y divide-zinc-200 rounded-xl border border-zinc-200 dark:divide-zinc-700 dark:border-zinc-700">
                @foreach ($this->stores as $idx => $row)
                    <div wire:key="st-{{ $row['store']->id }}" class="flex items-center justify-between gap-3 px-4 py-3">
                        <div>
                            <div class="font-medium">
                                {{ $row['store']->full_name }}
                                @if ($idx === 0 && $this->stores->count() > 1)
                                    <flux:badge size="sm" color="green">Termurah</flux:badge>
                                @endif
                            </div>
                            <div class="text-sm text-zinc-500">
                                {{ $row['count'] }}x dibeli
                                · terakhir {{ $fmt($row['last']->unit_price) }} ({{ $row['last']->trip->shopped_at->translatedFormat('d M') }})
                                · terendah {{ $fmt($row['min']) }}
                            </div>
                        </div>
                        <div class="text-right">
                            <div class="font-semibold">{{ $fmt($row['avg']) }}/{{ $label }}</div>
                            <div class="text-sm text-zinc-500">
                                @if ($row['diff_pct'] >= 0.5)
                                    +{{ number_format($row['diff_pct'], 0) }}% vs termurah
                                @else
                                    rata-rata
                                @endif
                            </div>
                        </div>
                    </div>
                @endforeach
            </div>
            @if ($this->stores->count() < 2)
                <div class="text-sm text-zinc-500">Perbandingan baru bermakna setelah produk ini dibeli di minimal 2 toko.</div>
            @endif
        </div>

        {{-- Grafik --}}
        <div class="space-y-2">
            <flux:heading size="lg">Riwayat harga (Rp/{{ $label }})</flux:heading>
            <div wire:ignore wire:key="chart-{{ $period }}-{{ (int) $excludePromo }}"
                 class="relative h-64 rounded-xl border border-zinc-200 p-3 dark:border-zinc-700"
                 x-data="{ datasets: @js($this->datasets) }"
                 x-init="
                    const palette = ['#2563eb', '#16a34a', '#dc2626', '#d97706', '#7c3aed', '#0891b2', '#db2777'];
                    const fmtDate = (v, opts) => new Date(v).toLocaleDateString('id-ID', { timeZone: 'Asia/Jakarta', ...opts });
                    new Chart($refs.canvas, {
                        type: 'line',
                        data: {
                            datasets: datasets.map((d, i) => ({
                                label: d.label,
                                data: d.data,
                                borderColor: palette[i % palette.length],
                                backgroundColor: palette[i % palette.length],
                                tension: 0.25,
                                pointRadius: 4,
                            })),
                        },
                        options: {
                            responsive: true,
                            maintainAspectRatio: false,
                            scales: {
                                x: { type: 'linear', ticks: { maxTicksLimit: 6, callback: v => fmtDate(v, { day: 'numeric', month: 'short' }) } },
                                y: { ticks: { callback: v => 'Rp ' + v.toLocaleString('id-ID') } },
                            },
                            plugins: {
                                tooltip: {
                                    callbacks: {
                                        title: items => fmtDate(items[0].parsed.x, { day: 'numeric', month: 'long', year: 'numeric' }),
                                        label: c => c.dataset.label + ': Rp ' + Math.round(c.parsed.y).toLocaleString('id-ID'),
                                    },
                                },
                            },
                        },
                    });
                 ">
                <canvas x-ref="canvas"></canvas>
            </div>
        </div>

        {{-- Riwayat pembelian --}}
        <div class="space-y-2">
            <flux:heading size="lg">Riwayat pembelian</flux:heading>
            <div class="divide-y divide-zinc-200 rounded-xl border border-zinc-200 dark:divide-zinc-700 dark:border-zinc-700">
                @foreach ($this->history as $item)
                    <a wire:key="h-{{ $item->id }}" href="{{ route('trips.show', $item->trip) }}" wire:navigate
                       class="flex items-center justify-between gap-3 px-4 py-3 hover:bg-zinc-50 dark:hover:bg-zinc-800">
                        <div>
                            <div class="font-medium">
                                {{ $item->trip->shopped_at->translatedFormat('d M Y') }} · {{ $item->trip->store->full_name }}
                                @if ($item->is_promo) <flux:badge size="sm" color="green">Promo</flux:badge> @endif
                            </div>
                            <div class="text-sm text-zinc-500">
                                @if ($item->brand) {{ $item->brand }} · @endif
                                {{ \App\Support\Fmt::num($item->quantity) }} × {{ \App\Support\Fmt::num($item->size) }} {{ $item->unit->code }}
                                · total {{ $fmt($item->total_price) }}
                            </div>
                        </div>
                        <div class="font-semibold">{{ $fmt($item->unit_price) }}/{{ $label }}</div>
                    </a>
                @endforeach
            </div>
            @if ($this->items->count() > 30)
                <div class="text-sm text-zinc-500">Menampilkan 30 pembelian terbaru.</div>
            @endif
        </div>
    @endif
</div>