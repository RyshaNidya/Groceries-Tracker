<?php

use App\Models\Store;
use App\Models\Trip;
use App\Models\TripItem;
use Carbon\Carbon;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

new #[Title('Riwayat Belanja')] class extends Component {
    use WithPagination;

    public string $storeId = '';
    public string $month = '';

    public function updatedStoreId(): void
    {
        $this->resetPage();
    }

    public function updatedMonth(): void
    {
        $this->resetPage();
    }

    private function baseQuery()
    {
        return Trip::query()
            ->when($this->storeId !== '', fn ($q) => $q->where('store_id', $this->storeId))
            ->when($this->month !== '', function ($q) {
                $d = Carbon::createFromFormat('!Y-m', $this->month);
                $q->whereBetween('shopped_at', [$d->copy()->startOfMonth()->toDateString(), $d->copy()->endOfMonth()->toDateString()]);
            });
    }

    #[Computed]
    public function stores()
    {
        return Store::orderBy('name')->orderBy('branch')->get();
    }

    #[Computed]
    public function trips()
    {
        return $this->baseQuery()
            ->with('store')
            ->withCount('items')
            ->withSum('items', 'total_price')
            ->orderByDesc('shopped_at')->orderByDesc('id')
            ->paginate(15);
    }

    #[Computed]
    public function periodTotal(): int
    {
        return (int) TripItem::whereIn('trip_id', $this->baseQuery()->select('id'))->sum('total_price');
    }
};
?>

<div class="mx-auto w-full max-w-3xl space-y-6">
    <div class="flex items-center justify-between">
        <flux:heading size="xl">Riwayat belanja</flux:heading>
        <flux:button variant="primary" icon="plus" :href="route('trips.create')" wire:navigate>Catat</flux:button>
    </div>

    @if (session('status'))
        <div class="rounded-lg bg-green-50 px-4 py-3 text-sm text-green-800 dark:bg-green-950 dark:text-green-200">{{ session('status') }}</div>
    @endif

    <div class="grid gap-3 sm:grid-cols-2">
        <flux:select wire:model.live="storeId">
            <option value="">Semua toko</option>
            @foreach ($this->stores as $store)
                <option value="{{ $store->id }}">{{ $store->full_name }}</option>
            @endforeach
        </flux:select>
        <flux:input wire:model.live="month" type="month" />
    </div>

    <div class="flex items-center justify-between rounded-xl bg-zinc-100 px-4 py-3 dark:bg-zinc-800">
        <span class="text-sm text-zinc-500">Total {{ $month || $storeId ? '(sesuai filter)' : '(semua)' }}</span>
        <span class="font-semibold">{{ \App\Support\Fmt::rupiah($this->periodTotal) }}</span>
    </div>

    <div class="divide-y divide-zinc-200 rounded-xl border border-zinc-200 dark:divide-zinc-700 dark:border-zinc-700">
        @forelse ($this->trips as $trip)
            <a wire:key="trip-{{ $trip->id }}" href="{{ route('trips.show', $trip) }}" wire:navigate
               class="flex items-center justify-between gap-3 px-4 py-3 hover:bg-zinc-50 dark:hover:bg-zinc-800">
                <div>
                    <div class="font-medium">{{ $trip->store->full_name }}</div>
                    <div class="text-sm text-zinc-500">
                        {{ $trip->shopped_at->translatedFormat('D, d M Y') }} · {{ $trip->items_count }} item
                    </div>
                </div>
                <div class="font-semibold">{{ \App\Support\Fmt::rupiah($trip->items_sum_total_price) }}</div>
            </a>
        @empty
            <div class="px-4 py-8 text-center text-zinc-500">Belum ada catatan belanja.</div>
        @endforelse
    </div>

    {{ $this->trips->links() }}
</div>