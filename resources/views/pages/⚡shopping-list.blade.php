<?php

use App\Models\Product;
use App\Models\ShoppingItem;
use App\Models\Store;
use App\Models\TripItem;
use App\Services\ShoppingPlanner;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Daftar Belanja')] class extends Component {
    public string $productId = '';
    public string $quantity = '1';
    public array $selectedStores = [];

    #[Computed]
    public function listItems()
    {
        return ShoppingItem::with('product.category')->orderBy('id')->get();
    }

    #[Computed]
    public function stores()
    {
        return Store::where('is_active', true)->orderBy('name')->orderBy('branch')->get();
    }

    #[Computed]
    public function availableProducts()
    {
        return Product::with('category')
            ->whereNotIn('id', ShoppingItem::select('product_id'))
            ->orderBy('name')
            ->get()
            ->groupBy(fn ($p) => $p->category->name)
            ->sortKeys();
    }

    #[Computed]
    public function selectedProduct(): ?Product
    {
        return $this->productId !== '' ? Product::find($this->productId) : null;
    }

    #[Computed]
    public function plan(): array
    {
        $tripItems = TripItem::with('trip.store')
            ->whereIn('product_id', $this->listItems->pluck('product_id'))
            ->whereHas('trip', fn ($q) => $q->where('shopped_at', '>=', now()->subMonths(6)->toDateString()))
            ->get();

        $allowed = count($this->selectedStores) > 0
            ? array_map('intval', $this->selectedStores)
            : $this->stores->pluck('id')->all();

        return app(ShoppingPlanner::class)->plan($this->listItems, $tripItems, $allowed);
    }

    public function add(): void
    {
        $this->validate([
            'productId' => ['required', Rule::exists('products', 'id'), Rule::unique('shopping_items', 'product_id')],
            'quantity' => ['required', 'numeric', 'gt:0', 'max:100000'],
        ], [
            'required' => ':attribute wajib diisi.',
            'exists' => ':attribute tidak valid.',
            'unique' => 'Produk ini sudah ada di daftar.',
            'numeric' => ':attribute harus berupa angka.',
            'gt' => ':attribute harus lebih dari 0.',
            'max' => ':attribute terlalu besar.',
        ], ['productId' => 'Produk', 'quantity' => 'Jumlah']);

        ShoppingItem::create(['product_id' => (int) $this->productId, 'quantity' => $this->quantity]);

        $this->reset('productId');
        $this->quantity = '1';
    }

    public function toggle(int $id): void
    {
        $item = ShoppingItem::findOrFail($id);
        $item->update(['is_checked' => ! $item->is_checked]);
    }

    public function remove(int $id): void
    {
        ShoppingItem::whereKey($id)->delete();
    }

    public function clearChecked(): void
    {
        ShoppingItem::where('is_checked', true)->delete();
    }

    public function clearAll(): void
    {
        ShoppingItem::query()->delete();
    }
};
?>

@php
    $plan = $this->plan;
    $rupiah = fn ($v) => \App\Support\Fmt::rupiah($v);
    $checkedCount = $this->listItems->where('is_checked', true)->count();
@endphp

<div class="mx-auto w-full max-w-3xl space-y-6">
    <div>
        <flux:heading size="xl">Daftar belanja</flux:heading>
        <div class="text-sm text-zinc-500">
            Harga acuan: harga terakhir di tiap toko dalam 6 bulan terakhir.
        </div>
    </div>

    {{-- Tambah item (di atas) --}}
    <form wire:submit="add" class="space-y-3 rounded-xl border border-zinc-200 p-4 dark:border-zinc-700">
        <flux:select wire:model.live="productId" label="Produk">
            <option value="">Pilih produk...</option>
            @foreach ($this->availableProducts as $categoryName => $group)
                <optgroup label="{{ $categoryName }}">
                    @foreach ($group as $p)
                        <option value="{{ $p->id }}">{{ $p->name }}</option>
                    @endforeach
                </optgroup>
            @endforeach
        </flux:select>

        <div class="flex items-end gap-3">
            <div class="flex-1">
                <flux:input wire:model="quantity" type="number" step="any" inputmode="decimal"
                    label="Jumlah{{ $this->selectedProduct ? ' ('.$this->selectedProduct->dimension->standardLabel().')' : '' }}" />
            </div>
            <flux:button type="submit" variant="primary" icon="plus">Tambah</flux:button>
        </div>
    </form>

    {{-- Pilihan toko --}}
    @if ($this->stores->count() > 1)
        <details class="rounded-xl border border-zinc-200 p-4 dark:border-zinc-700">
            <summary class="cursor-pointer text-sm font-medium">
                Toko yang mau dikunjungi ({{ count($selectedStores) > 0 ? count($selectedStores).' dipilih' : 'semua' }})
            </summary>
            <div class="mt-3 space-y-2">
                <div class="text-xs text-zinc-500">Centang untuk membatasi rencana ke toko tertentu. Kosongkan untuk memakai semua toko aktif.</div>
                <flux:checkbox.group wire:model.live="selectedStores">
                    @foreach ($this->stores as $store)
                        <flux:checkbox :value="$store->id" :label="$store->full_name" />
                    @endforeach
                </flux:checkbox.group>
            </div>
        </details>
    @endif

    @if ($this->listItems->isEmpty())
        <div class="rounded-xl border border-zinc-200 px-4 py-8 text-center text-zinc-500 dark:border-zinc-700">
            Daftar masih kosong. Tambahkan produk yang mau dibeli.
        </div>
    @else
        {{-- Total --}}
        <div class="rounded-xl border border-green-200 bg-green-50 p-4 dark:border-green-900 dark:bg-green-950">
            <div class="text-sm text-green-800 dark:text-green-200">Estimasi total</div>
            <div class="text-2xl font-semibold text-green-900 dark:text-green-100">≈ {{ $rupiah($plan['total']) }}</div>
            <div class="text-sm text-green-800 dark:text-green-200">
                {{ $plan['priced'] }} dari {{ $plan['count'] }} item punya data harga · {{ $plan['by_store']->count() }} toko
            </div>
        </div>

        {{-- Per toko --}}
        @foreach ($plan['by_store'] as $group)
            <div wire:key="g-{{ $group['store']->id }}" class="rounded-xl border border-zinc-200 p-4 dark:border-zinc-700">
                <div class="flex items-center justify-between gap-3">
                    <div class="font-semibold">{{ $group['store']->full_name }}</div>
                    <div class="font-semibold">{{ $rupiah($group['subtotal']) }}</div>
                </div>

                <div class="mt-2 divide-y divide-zinc-200 dark:divide-zinc-700">
                    @foreach ($group['rows'] as $row)
                        @php
                            $item = $row['item'];
                            $label = $item->product->dimension->standardLabel();
                            $next = $row['options']->get(1);
                        @endphp
                        <div wire:key="sl-{{ $item->id }}" class="flex items-start gap-3 py-2">
                            <input type="checkbox" class="mt-1 size-5 rounded" wire:click="toggle({{ $item->id }})" @checked($item->is_checked)>
                            <div class="min-w-0 flex-1 {{ $item->is_checked ? 'line-through opacity-50' : '' }}">
                                <div class="font-medium">{{ $item->product->name }}</div>
                                <div class="text-sm text-zinc-500">
                                    {{ \App\Support\Fmt::num($item->quantity) }} {{ $label }} × {{ $rupiah($row['best']['price']) }}/{{ $label }}
                                </div>
                                @if ($next)
                                    <div class="text-xs text-zinc-500">
                                        Alternatif: {{ $next['store']->full_name }} {{ $rupiah($next['price']) }}/{{ $label }}
                                        (+{{ number_format(($next['price'] / $row['best']['price'] - 1) * 100, 0) }}%)
                                    </div>
                                @endif
                            </div>
                            <div class="text-right font-semibold">{{ $rupiah($row['cost']) }}</div>
                            <flux:button size="sm" variant="ghost" icon="trash" wire:click="remove({{ $item->id }})" aria-label="Hapus" />
                        </div>
                    @endforeach
                </div>
            </div>
        @endforeach

        {{-- Tanpa data harga --}}
        @if ($plan['unpriced']->isNotEmpty())
            <div class="rounded-xl border border-zinc-200 p-4 dark:border-zinc-700">
                <div class="font-semibold">Belum ada data harga</div>
                <div class="text-sm text-zinc-500">
                    Tidak ada catatan dalam 6 bulan terakhir{{ count($selectedStores) > 0 ? ' di toko yang dipilih' : '' }}. Tidak masuk estimasi.
                </div>
                <div class="mt-2 divide-y divide-zinc-200 dark:divide-zinc-700">
                    @foreach ($plan['unpriced'] as $row)
                        @php $item = $row['item']; @endphp
                        <div wire:key="up-{{ $item->id }}" class="flex items-center gap-3 py-2">
                            <input type="checkbox" class="size-5 rounded" wire:click="toggle({{ $item->id }})" @checked($item->is_checked)>
                            <div class="flex-1 {{ $item->is_checked ? 'line-through opacity-50' : '' }}">
                                <span class="font-medium">{{ $item->product->name }}</span>
                                <span class="text-sm text-zinc-500">· {{ \App\Support\Fmt::num($item->quantity) }} {{ $item->product->dimension->standardLabel() }}</span>
                            </div>
                            <flux:button size="sm" variant="ghost" icon="trash" wire:click="remove({{ $item->id }})" aria-label="Hapus" />
                        </div>
                    @endforeach
                </div>
            </div>
        @endif

        {{-- Pembanding satu toko --}}
        @if ($plan['single']->isNotEmpty())
            <details class="rounded-xl border border-zinc-200 p-4 dark:border-zinc-700">
                <summary class="cursor-pointer text-sm font-medium">Bandingkan: belanja di satu toko saja</summary>
                <div class="mt-2 divide-y divide-zinc-200 dark:divide-zinc-700">
                    @foreach ($plan['single'] as $s)
                        <div wire:key="ss-{{ $s['store']->id }}" class="flex items-center justify-between gap-3 py-2">
                            <div>
                                <div class="font-medium">{{ $s['store']->full_name }}</div>
                                <div class="text-sm text-zinc-500">
                                    {{ $s['covered'] }} dari {{ $plan['count'] }} item ada datanya
                                    @if ($s['extra'] >= 1)
                                        · +{{ $rupiah($s['extra']) }} dibanding rencana di atas
                                    @endif
                                </div>
                            </div>
                            <div class="font-semibold">{{ $rupiah($s['total']) }}</div>
                        </div>
                    @endforeach
                </div>
                <div class="mt-2 text-xs text-zinc-500">
                    Total satu toko hanya menghitung item yang ada datanya di toko itu. Bandingkan dengan kolom "ada datanya".
                </div>
            </details>
        @endif

        {{-- Aksi --}}
        <div class="flex flex-wrap gap-2">
            @if ($checkedCount > 0)
                <flux:button size="sm" wire:click="clearChecked" wire:confirm="Hapus {{ $checkedCount }} item yang sudah dicentang?">
                    Hapus yang sudah dicentang ({{ $checkedCount }})
                </flux:button>
            @endif
            <flux:button size="sm" variant="ghost" wire:click="clearAll" wire:confirm="Kosongkan seluruh daftar?">Kosongkan daftar</flux:button>
            <flux:button size="sm" variant="primary" icon="plus" :href="route('trips.create')" wire:navigate>Catat belanja</flux:button>
        </div>
    @endif
</div>