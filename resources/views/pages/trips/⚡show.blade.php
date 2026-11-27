<?php

use App\Models\Trip;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Detail Belanja')] class extends Component {
    public Trip $trip;

    public function mount(Trip $trip): void
    {
        $this->trip = $trip->load('store', 'items.product.category', 'items.unit');
    }

    public function delete(): void
    {
        $this->trip->delete();
        session()->flash('status', 'Belanja dihapus.');
        $this->redirectRoute('trips.index', navigate: true);
    }
};
?>

<div class="mx-auto w-full max-w-3xl space-y-6">
    <div class="flex items-start justify-between gap-3">
        <div>
            <flux:heading size="xl">{{ $trip->store->full_name }}</flux:heading>
            <div class="text-sm text-zinc-500">{{ $trip->shopped_at->translatedFormat('l, d F Y') }}</div>
        </div>
        <div class="flex gap-1">
            <flux:button size="sm" icon="pencil-square" :href="route('trips.edit', $trip)" wire:navigate>Ubah</flux:button>
            <flux:button size="sm" variant="ghost" icon="trash" wire:click="delete" wire:confirm="Hapus seluruh catatan belanja ini?" aria-label="Hapus" />
        </div>
    </div>

    @if (session('status'))
        <div class="rounded-lg bg-green-50 px-4 py-3 text-sm text-green-800 dark:bg-green-950 dark:text-green-200">{{ session('status') }}</div>
    @endif

    <div class="divide-y divide-zinc-200 rounded-xl border border-zinc-200 dark:divide-zinc-700 dark:border-zinc-700">
        @foreach ($trip->items as $item)
            <div wire:key="ti-{{ $item->id }}" class="flex items-start justify-between gap-3 px-4 py-3">
                <div>
                    <div class="font-medium">
                        <a href="{{ route('prices.show', $item->product) }}" wire:navigate class="hover:underline">{{ $item->product->name }}</a>
                        {{-- {{ $item->product->name }} --}}
                        @if ($item->brand) <span class="font-normal text-zinc-500">· {{ $item->brand }}</span> @endif
                        @if ($item->is_promo) <flux:badge size="sm" color="green">Promo</flux:badge> @endif
                    </div>
                    <div class="text-sm text-zinc-500">
                        {{ \App\Support\Fmt::num($item->quantity) }} × {{ \App\Support\Fmt::num($item->size) }} {{ $item->unit->code }}
                        · {{ \App\Support\Fmt::rupiah($item->unit_price) }}/{{ $item->product->dimension->standardLabel() }}
                    </div>
                    @if ($item->is_promo && $item->normal_price)
                        <div class="text-sm text-green-700 dark:text-green-400">
                            Hemat {{ \App\Support\Fmt::rupiah($item->normal_price - $item->total_price) }} dari harga normal
                        </div>
                    @endif
                </div>
                <div class="font-semibold">{{ \App\Support\Fmt::rupiah($item->total_price) }}</div>
            </div>
        @endforeach
    </div>

    <div class="flex items-center justify-between rounded-xl bg-zinc-100 px-4 py-3 dark:bg-zinc-800">
        <span class="text-sm text-zinc-500">Total</span>
        <span class="text-lg font-semibold">{{ \App\Support\Fmt::rupiah($trip->total) }}</span>
    </div>

    @if ($trip->note)
        <div class="text-sm text-zinc-600 dark:text-zinc-300">{{ $trip->note }}</div>
    @endif

    <flux:button variant="ghost" icon="arrow-left" :href="route('trips.index')" wire:navigate>Kembali ke riwayat</flux:button>
</div>