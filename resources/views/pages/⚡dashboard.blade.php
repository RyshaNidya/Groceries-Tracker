<?php

use App\Models\Trip;
use App\Models\TripItem;
use App\Services\StoreAnalyzer;
use Carbon\Carbon;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Dashboard')] class extends Component {
    public string $month = '';

    public function mount(): void
    {
        $this->month = now()->format('Y-m');
    }

    private function monthStart(): Carbon
    {
        try {
            $d = Carbon::createFromFormat('!Y-m', $this->month);
        } catch (\Throwable) {
            $d = null;
        }

        return $d instanceof Carbon ? $d->startOfMonth() : now()->startOfMonth();
    }

    /** @return array{0: Carbon, 1: Carbon, 2: Carbon, 3: Carbon} */
    private function period(): array
    {
        $start = $this->monthStart();
        $end = $start->copy()->endOfMonth();
        $prevStart = $start->copy()->subMonthNoOverflow();
        $prevEnd = $prevStart->copy()->endOfMonth();

        // Bulan berjalan dibandingkan dengan rentang hari yang setara bulan lalu
        if ($start->format('Y-m') === now()->format('Y-m')) {
            $prevEnd = $prevStart->copy()->addDays(min(now()->day, $prevStart->daysInMonth) - 1);
        }

        return [$start, $end, $prevStart, $prevEnd];
    }

    private function between(Carbon $from, Carbon $to): \Closure
    {
        return fn ($q) => $q->whereBetween('shopped_at', [$from->toDateString(), $to->toDateString()]);
    }

    #[Computed]
    public function items()
    {
        [$from, $to] = $this->period();

        return TripItem::with(['trip.store', 'product.category'])
            ->whereHas('trip', $this->between($from, $to))
            ->get();
    }

    #[Computed]
    public function stats(): array
    {
        [, , $pFrom, $pTo] = $this->period();

        $total = (int) $this->items->sum('total_price');
        $trips = $this->items->pluck('trip_id')->unique()->count();
        $prev = (int) TripItem::whereHas('trip', $this->between($pFrom, $pTo))->sum('total_price');

        return [
            'total' => $total,
            'trips' => $trips,
            'avg' => $trips > 0 ? intdiv($total, $trips) : 0,
            'prev' => $prev,
            'delta' => $prev > 0 ? (($total - $prev) / $prev) * 100 : null,
            'is_current' => $this->monthStart()->format('Y-m') === now()->format('Y-m'),
        ];
    }

    #[Computed]
    public function byCategory()
    {
        return $this->items
            ->groupBy(fn ($i) => $i->product->category->name)
            ->map(fn ($g) => (int) $g->sum('total_price'))
            ->sortDesc();
    }

    #[Computed]
    public function byStore()
    {
        return $this->items
            ->groupBy(fn ($i) => $i->trip->store->full_name)
            ->map(fn ($g) => (int) $g->sum('total_price'))
            ->sortDesc();
    }

    #[Computed]
    public function topProducts()
    {
        return $this->items
            ->groupBy(fn ($i) => $i->product->name)
            ->map(fn ($g) => (int) $g->sum('total_price'))
            ->sortDesc()
            ->take(5);
    }

    #[Computed]
    public function recentTrips()
    {
        return Trip::with('store')
            ->withSum('items', 'total_price')
            ->orderByDesc('shopped_at')->orderByDesc('id')
            ->take(5)
            ->get();
    }

    #[Computed]
    public function budgetStatus()
    {
        return app(\App\Services\BudgetTracker::class)->status($this->items);
    }

    #[Computed]
    public function saving(): array
    {
        $items = TripItem::with(['trip.store', 'product.category'])
            ->whereHas('trip', fn ($q) => $q->where('shopped_at', '>=', now()->subMonths(6)->toDateString()))
            ->get();

        $r = app(StoreAnalyzer::class)->analyze($items);

        return ['savings' => $r['savings'], 'spend' => $r['spend']];
    }
};
?>

@php
    $st = $this->stats;
    $rupiah = fn ($v) => \App\Support\Fmt::rupiah($v);
@endphp

<div class="mx-auto w-full max-w-3xl space-y-6">
    <div class="flex items-center justify-between gap-3">
        <flux:heading size="xl">Dashboard</flux:heading>
        <flux:button variant="primary" icon="plus" :href="route('trips.create')" wire:navigate>Catat</flux:button>
    </div>

    <flux:input wire:model.live="month" type="month" label="Bulan" />

    @if ($st['trips'] === 0)
        <div class="rounded-xl border border-zinc-200 px-4 py-8 text-center text-zinc-500 dark:border-zinc-700">
            Belum ada belanja di bulan ini.
        </div>
    @else
        {{-- Ringkasan --}}
        <div class="grid grid-cols-2 gap-3">
            <div class="col-span-2 rounded-xl border border-zinc-200 p-4 dark:border-zinc-700">
                <div class="text-sm text-zinc-500">Total pengeluaran</div>
                <div class="text-2xl font-semibold">{{ $rupiah($st['total']) }}</div>
                <div class="mt-1 text-sm">
                    @if ($st['delta'] === null)
                        <span class="text-zinc-500">Belum ada data pembanding bulan lalu.</span>
                    @elseif ($st['delta'] > 0.5)
                        <span class="text-red-600 dark:text-red-400">Naik {{ number_format($st['delta'], 0) }}%</span>
                        <span class="text-zinc-500">{{ $st['is_current'] ? 'dari periode setara bulan lalu' : 'dari bulan sebelumnya' }} ({{ $rupiah($st['prev']) }})</span>
                    @elseif ($st['delta'] < -0.5)
                        <span class="text-green-700 dark:text-green-400">Turun {{ number_format(abs($st['delta']), 0) }}%</span>
                        <span class="text-zinc-500">{{ $st['is_current'] ? 'dari periode setara bulan lalu' : 'dari bulan sebelumnya' }} ({{ $rupiah($st['prev']) }})</span>
                    @else
                        <span class="text-zinc-500">Sama seperti {{ $st['is_current'] ? 'periode setara bulan lalu' : 'bulan sebelumnya' }} ({{ $rupiah($st['prev']) }})</span>
                    @endif
                </div>
            </div>
            <div class="rounded-xl border border-zinc-200 p-4 dark:border-zinc-700">
                <div class="text-sm text-zinc-500">Jumlah belanja</div>
                <div class="text-xl font-semibold">{{ $st['trips'] }}x</div>
            </div>
            <div class="rounded-xl border border-zinc-200 p-4 dark:border-zinc-700">
                <div class="text-sm text-zinc-500">Rata-rata per belanja</div>
                <div class="text-xl font-semibold">{{ $rupiah($st['avg']) }}</div>
            </div>
        </div>

        {{-- Batang per kategori dan toko --}}
        @foreach ([['Per kategori', $this->byCategory], ['Per toko', $this->byStore]] as [$title, $rows])
            <div class="space-y-2">
                <flux:heading size="lg">{{ $title }}</flux:heading>
                <div class="space-y-3 rounded-xl border border-zinc-200 p-4 dark:border-zinc-700">
                    @foreach ($rows as $name => $value)
                        @php $pct = $st['total'] > 0 ? $value / $st['total'] * 100 : 0; @endphp
                        <div wire:key="{{ \Illuminate\Support\Str::slug($title) }}-{{ $loop->index }}">
                            <div class="flex justify-between gap-3 text-sm">
                                <span class="font-medium">{{ $name }}</span>
                                <span>{{ $rupiah($value) }} <span class="text-zinc-500">({{ number_format($pct, 0) }}%)</span></span>
                            </div>
                            <div class="mt-1 h-2 rounded-full bg-zinc-200 dark:bg-zinc-700">
                                <div class="h-2 rounded-full bg-blue-600" style="width: {{ number_format($pct, 1, '.', '') }}%"></div>
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>
        @endforeach

        {{-- Produk terboros --}}
        <div class="space-y-2">
            <flux:heading size="lg">Produk dengan pengeluaran terbesar</flux:heading>
            <div class="divide-y divide-zinc-200 rounded-xl border border-zinc-200 dark:divide-zinc-700 dark:border-zinc-700">
                @foreach ($this->topProducts as $name => $value)
                    <div wire:key="top-{{ $loop->index }}" class="flex justify-between gap-3 px-4 py-3">
                        <span class="font-medium">{{ $name }}</span>
                        <span>{{ $rupiah($value) }}</span>
                    </div>
                @endforeach
            </div>
        </div>
    @endif

        {{-- Budget --}}
    @php $budgets = $this->budgetStatus; @endphp
    <div class="space-y-2">
        <div class="flex items-center justify-between">
            <flux:heading size="lg">Budget</flux:heading>
            <flux:button size="sm" variant="ghost" :href="route('budgets.index')" wire:navigate>Atur</flux:button>
        </div>

        @if ($budgets->isEmpty())
            <div class="rounded-xl border border-zinc-200 px-4 py-4 text-sm text-zinc-500 dark:border-zinc-700">
                Belum ada budget. Atur batas pengeluaran supaya ada peringatan sebelum kebablasan.
            </div>
        @else
            <div class="space-y-4 rounded-xl border border-zinc-200 p-4 dark:border-zinc-700">
                @foreach ($budgets as $b)
                    @php $bar = ['ok' => 'bg-blue-600', 'warning' => 'bg-amber-500', 'over' => 'bg-red-600'][$b['level']]; @endphp
                    <div wire:key="bd-{{ $loop->index }}">
                        <div class="flex justify-between gap-3 text-sm">
                            <span class="font-medium">{{ $b['label'] }}</span>
                            <span>{{ $rupiah($b['spent']) }} <span class="text-zinc-500">/ {{ $rupiah($b['budget']) }}</span></span>
                        </div>
                        <div class="mt-1 h-2 rounded-full bg-zinc-200 dark:bg-zinc-700">
                            <div class="h-2 rounded-full {{ $bar }}" style="width: {{ number_format(min(100, $b['pct']), 1, '.', '') }}%"></div>
                        </div>
                        <div class="mt-1 text-xs">
                            @if ($b['level'] === 'over')
                                <span class="text-red-600 dark:text-red-400">Lewat budget {{ $rupiah(-$b['remaining']) }}</span>
                            @elseif ($b['level'] === 'warning')
                                <span class="text-amber-600 dark:text-amber-400">Hampir habis: sisa {{ $rupiah($b['remaining']) }} ({{ number_format($b['pct'], 0) }}% terpakai)</span>
                            @else
                                <span class="text-zinc-500">Sisa {{ $rupiah($b['remaining']) }} ({{ number_format($b['pct'], 0) }}% terpakai)</span>
                            @endif
                        </div>
                    </div>
                @endforeach
            </div>
        @endif
    </div>

    {{-- Potensi hemat --}}
    @php $sv = $this->saving; @endphp
    <a href="{{ route('analysis.index') }}" wire:navigate
       class="block rounded-xl border border-green-200 bg-green-50 p-4 hover:bg-green-100 dark:border-green-900 dark:bg-green-950 dark:hover:bg-green-900">
        <div class="text-sm text-green-800 dark:text-green-200">Potensi hemat (6 bulan terakhir)</div>
        @if ($sv['savings'] >= 1)
            <div class="text-xl font-semibold text-green-900 dark:text-green-100">≈ {{ $rupiah($sv['savings']) }}</div>
            <div class="text-sm text-green-800 dark:text-green-200">
                Estimasi kalau selalu beli di toko termurah per produk. Lihat rinciannya →
            </div>
        @else
            <div class="text-sm text-green-800 dark:text-green-200">
                Belum ada produk yang dibeli di 2 toko atau lebih. Beli produk yang sama di toko berbeda untuk melihat perbandingan.
            </div>
        @endif
    </a>

    {{-- Belanja terakhir --}}
    <div class="space-y-2">
        <div class="flex items-center justify-between">
            <flux:heading size="lg">Belanja terakhir</flux:heading>
            <flux:button size="sm" variant="ghost" :href="route('trips.index')" wire:navigate>Semua</flux:button>
        </div>
        <div class="divide-y divide-zinc-200 rounded-xl border border-zinc-200 dark:divide-zinc-700 dark:border-zinc-700">
            @forelse ($this->recentTrips as $trip)
                <a wire:key="rt-{{ $trip->id }}" href="{{ route('trips.show', $trip) }}" wire:navigate
                   class="flex items-center justify-between gap-3 px-4 py-3 hover:bg-zinc-50 dark:hover:bg-zinc-800">
                    <div>
                        <div class="font-medium">{{ $trip->store->full_name }}</div>
                        <div class="text-sm text-zinc-500">{{ $trip->shopped_at->translatedFormat('D, d M Y') }}</div>
                    </div>
                    <div class="font-semibold">{{ $rupiah($trip->items_sum_total_price) }}</div>
                </a>
            @empty
                <div class="px-4 py-8 text-center text-zinc-500">Belum ada catatan belanja.</div>
            @endforelse
        </div>
    </div>
</div>