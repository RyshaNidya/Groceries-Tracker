<?php

use App\Models\Product;
use App\Models\Store;
use App\Models\Trip;
use App\Models\TripItem;
use App\Models\Unit;
use App\Services\UnitPriceCalculator;
use App\Support\Fmt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Catat Belanja')] class extends Component {
    public ?int $tripId = null;
    public string $storeId = '';
    public string $shoppedAt = '';
    public string $note = '';
    public array $items = [];

    public function mount(?Trip $trip = null): void
    {
        // Livewire bisa menyuntik Trip kosong di route "create", jadi cek exists
        if ($trip?->exists) {
            $this->tripId = $trip->id;
            $this->storeId = (string) $trip->store_id;
            $this->shoppedAt = $trip->shopped_at->format('Y-m-d');
            $this->note = $trip->note ?? '';
            $this->items = $trip->items()->orderBy('id')->get()->map(fn ($i) => [
                'key' => Str::random(8),
                'product_id' => (string) $i->product_id,
                'brand' => $i->brand ?? '',
                'quantity' => (string) $i->quantity,
                'size' => (string) $i->size,
                'unit_id' => (string) $i->unit_id,
                'total_price' => (string) $i->total_price,
                'is_promo' => $i->is_promo,
                'normal_price' => $i->normal_price ? (string) $i->normal_price : '',
            ])->all();
        } else {
            $this->shoppedAt = now()->format('Y-m-d');
            $this->storeId = (string) (Trip::latest('shopped_at')->latest('id')->value('store_id') ?? '');
            $this->items = [$this->blankItem()];
        }
    }

    private function blankItem(): array
    {
        return [
            'key' => Str::random(8),
            'product_id' => '',
            'brand' => '',
            'quantity' => '1',
            'size' => '',
            'unit_id' => '',
            'total_price' => '',
            'is_promo' => false,
            'normal_price' => '',
        ];
    }

    #[Computed]
    public function stores()
    {
        return Store::where('is_active', true)
            ->when($this->storeId !== '', fn ($q) => $q->orWhere('id', $this->storeId))
            ->orderBy('name')->orderBy('branch')->get();
    }

    #[Computed]
    public function products()
    {
        return Product::with('category')->orderBy('name')->get();
    }

    #[Computed]
    public function productsByCategory()
    {
        return $this->products->groupBy(fn ($p) => $p->category->name)->sortKeys();
    }

    #[Computed]
    public function units()
    {
        return Unit::orderByDesc('factor')->get();
    }

    #[Computed]
    public function total(): int
    {
        return (int) collect($this->items)->sum(fn ($i) => (int) ($i['total_price'] ?? 0));
    }

    /** Pembelian terakhir tiap produk yang sedang dipilih */
    #[Computed]
    public function lastInfo(): array
    {
        $ids = collect($this->items)->pluck('product_id')->filter()->map(fn ($v) => (int) $v)->unique();
        $info = [];

        foreach ($ids as $id) {
            $last = TripItem::query()
                ->join('trips', 'trips.id', '=', 'trip_items.trip_id')
                ->where('trip_items.product_id', $id)
                ->when($this->tripId, fn ($q) => $q->where('trip_items.trip_id', '!=', $this->tripId))
                ->orderByDesc('trips.shopped_at')->orderByDesc('trip_items.id')
                ->select('trip_items.*')
                ->with('trip.store')
                ->first();

            if ($last) {
                $label = $this->products->firstWhere('id', $id)?->dimension->standardLabel();
                $info[$id] = 'Terakhir: '.Fmt::rupiah($last->unit_price).'/'.$label
                    .' di '.$last->trip->store->full_name
                    .' ('.$last->trip->shopped_at->translatedFormat('d M').')';
            }
        }

        return $info;
    }

    public function preview(array $item): ?string
    {
        $unit = $this->units->firstWhere('id', (int) ($item['unit_id'] ?? 0));
        $qty = (float) ($item['quantity'] ?? 0);
        $size = (float) ($item['size'] ?? 0);
        $price = (int) ($item['total_price'] ?? 0);

        if (! $unit || $qty <= 0 || $size <= 0 || $price <= 0) {
            return null;
        }

        $r = app(UnitPriceCalculator::class)->calculate($qty, $size, $unit, $price);

        return Fmt::rupiah($r['unit_price']).' / '.$unit->dimension->standardLabel();
    }

    /** Isi otomatis dari pembelian terakhir saat produk dipilih */
    public function updated(string $name, mixed $value): void
    {
        if (! preg_match('/^items\.(\d+)\.product_id$/', $name, $m)) {
            return;
        }

        $i = (int) $m[1];
        $this->items[$i]['brand'] = '';
        $this->items[$i]['size'] = '';
        $this->items[$i]['unit_id'] = '';

        if ($value === '' || $value === null) {
            return;
        }

        $last = TripItem::where('product_id', (int) $value)->latest('id')->first();

        if ($last) {
            $this->items[$i]['brand'] = $last->brand ?? '';
            $this->items[$i]['size'] = (string) $last->size;
            $this->items[$i]['unit_id'] = (string) $last->unit_id;
        } else {
            $product = $this->products->firstWhere('id', (int) $value);
            if ($product?->default_unit_id) {
                $this->items[$i]['unit_id'] = (string) $product->default_unit_id;
            }
        }
    }

    public function addItem(): void
    {
        $this->items[] = $this->blankItem();
    }

    public function removeItem(int $index): void
    {
        unset($this->items[$index]);
        $this->items = array_values($this->items);

        if (count($this->items) === 0) {
            $this->items[] = $this->blankItem();
        }
    }

    public function save(): void
    {
        $this->validate([
            'storeId' => ['required', Rule::exists('stores', 'id')],
            'shoppedAt' => ['required', 'date', 'before_or_equal:today'],
            'note' => ['nullable', 'string', 'max:500'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.product_id' => ['required', Rule::exists('products', 'id')],
            'items.*.brand' => ['nullable', 'string', 'max:100'],
            'items.*.quantity' => ['required', 'numeric', 'gt:0', 'max:100000'],
            'items.*.size' => ['required', 'numeric', 'gt:0', 'max:10000000'],
            'items.*.unit_id' => ['required', Rule::exists('units', 'id')],
            'items.*.total_price' => ['required', 'integer', 'min:1', 'max:1000000000'],
            'items.*.is_promo' => ['boolean'],
            'items.*.normal_price' => ['nullable', 'integer', 'min:1'],
        ], [
            'required' => ':attribute wajib diisi.',
            'numeric' => ':attribute harus berupa angka.',
            'integer' => ':attribute harus bilangan bulat (tanpa titik/koma).',
            'gt' => ':attribute harus lebih dari 0.',
            'min' => ':attribute tidak valid.',
            'max' => ':attribute terlalu besar.',
            'exists' => ':attribute tidak valid.',
            'before_or_equal' => 'Tanggal tidak boleh di masa depan.',
            'items.min' => 'Minimal satu item.',
        ], [
            'storeId' => 'Toko',
            'shoppedAt' => 'Tanggal',
            'items.*.product_id' => 'Produk',
            'items.*.quantity' => 'Jumlah',
            'items.*.size' => 'Ukuran',
            'items.*.unit_id' => 'Satuan',
            'items.*.total_price' => 'Harga',
            'items.*.normal_price' => 'Harga normal',
        ]);

        // Cek yang tidak bisa dilakukan aturan biasa
        foreach ($this->items as $i => $item) {
            $product = $this->products->firstWhere('id', (int) $item['product_id']);
            $unit = $this->units->firstWhere('id', (int) $item['unit_id']);

            if ($product->dimension !== $unit->dimension) {
                $this->addError("items.$i.unit_id", "Satuan tidak cocok dengan produk {$product->name}.");

                return;
            }

            if ($item['is_promo'] && $item['normal_price'] !== '' && (int) $item['normal_price'] < (int) $item['total_price']) {
                $this->addError("items.$i.normal_price", 'Harga normal tidak boleh lebih kecil dari harga bayar.');

                return;
            }
        }

        $trip = DB::transaction(function () {
            $trip = $this->tripId ? Trip::findOrFail($this->tripId) : new Trip;
            $trip->fill([
                'store_id' => (int) $this->storeId,
                'shopped_at' => $this->shoppedAt,
                'note' => trim($this->note) ?: null,
            ])->save();

            if ($this->tripId) {
                $trip->items()->delete();
            }

            foreach ($this->items as $item) {
                $trip->items()->create([
                    'product_id' => (int) $item['product_id'],
                    'brand' => trim($item['brand']) ?: null,
                    'quantity' => $item['quantity'],
                    'size' => $item['size'],
                    'unit_id' => (int) $item['unit_id'],
                    'total_price' => (int) $item['total_price'],
                    'is_promo' => (bool) $item['is_promo'],
                    'normal_price' => ($item['is_promo'] && $item['normal_price'] !== '') ? (int) $item['normal_price'] : null,
                ]);
            }

            return $trip;
        });

        session()->flash('status', 'Belanja disimpan.');
        $this->redirectRoute('trips.show', ['trip' => $trip->id], navigate: true);
    }
};
?>

<div class="mx-auto w-full max-w-3xl space-y-6">
    <flux:heading size="xl">{{ $tripId ? 'Ubah belanja' : 'Catat belanja' }}</flux:heading>

    <form wire:submit="save" class="space-y-6">
        <div class="grid gap-4 sm:grid-cols-2">
            <flux:select wire:model="storeId" label="Toko">
                <option value="">Pilih toko...</option>
                @foreach ($this->stores as $store)
                    <option value="{{ $store->id }}">{{ $store->full_name }}</option>
                @endforeach
            </flux:select>
            <flux:input wire:model="shoppedAt" type="date" label="Tanggal" />
        </div>

        <div class="space-y-4">
            @foreach ($items as $i => $item)
                @php
                    $dimension = $this->products->firstWhere('id', (int) $item['product_id'])?->dimension;
                    $pid = (int) $item['product_id'];
                @endphp

                <div wire:key="item-{{ $item['key'] }}" class="space-y-3 rounded-xl border border-zinc-200 p-4 dark:border-zinc-700">
                    <div class="flex items-end gap-2">
                        <div class="flex-1">
                            <flux:select wire:model.live="items.{{ $i }}.product_id" label="Produk #{{ $i + 1 }}">
                                <option value="">Pilih produk...</option>
                                @foreach ($this->productsByCategory as $categoryName => $group)
                                    <optgroup label="{{ $categoryName }}">
                                        @foreach ($group as $p)
                                            <option value="{{ $p->id }}">{{ $p->name }}</option>
                                        @endforeach
                                    </optgroup>
                                @endforeach
                            </flux:select>
                        </div>
                        <flux:button type="button" variant="ghost" icon="trash" wire:click="removeItem({{ $i }})" aria-label="Hapus item" />
                    </div>

                    @if ($pid && isset($this->lastInfo[$pid]))
                        <div class="text-sm text-zinc-500">{{ $this->lastInfo[$pid] }}</div>
                    @endif

                    <flux:input wire:model.blur="items.{{ $i }}.brand" label="Merek (opsional)" />

                    <div class="grid grid-cols-3 gap-3">
                        <flux:input wire:model.blur="items.{{ $i }}.quantity" type="number" step="any" inputmode="decimal" label="Jumlah" />
                        <flux:input wire:model.blur="items.{{ $i }}.size" type="number" step="any" inputmode="decimal" label="Isi/ukuran" />
                        <flux:select wire:model.live="items.{{ $i }}.unit_id" label="Satuan" :disabled="! $dimension">
                            <option value="">-</option>
                            @foreach ($this->units->where('dimension', $dimension) as $u)
                                <option value="{{ $u->id }}">{{ $u->code }}</option>
                            @endforeach
                        </flux:select>
                    </div>

                    <flux:input wire:model.blur="items.{{ $i }}.total_price" type="number" step="1" inputmode="numeric" label="Total harga dibayar (Rp)" />

                    @if ($preview = $this->preview($item))
                        <div class="text-sm font-medium text-green-700 dark:text-green-400">≈ {{ $preview }}</div>
                    @endif

                    <flux:switch wire:model.live="items.{{ $i }}.is_promo" label="Harga promo / diskon" />
                    @if ($item['is_promo'])
                        <flux:input wire:model.blur="items.{{ $i }}.normal_price" type="number" step="1" inputmode="numeric" label="Harga normal (Rp, opsional)" />
                    @endif
                </div>
            @endforeach

            <flux:button type="button" icon="plus" wire:click="addItem" class="w-full">Tambah item</flux:button>
        </div>

        <flux:textarea wire:model="note" label="Catatan (opsional)" rows="2" />

        <div class="flex items-center justify-between rounded-xl bg-zinc-100 px-4 py-3 dark:bg-zinc-800">
            <span class="text-sm text-zinc-500">Total</span>
            <span class="text-lg font-semibold">{{ \App\Support\Fmt::rupiah($this->total) }}</span>
        </div>

        <div class="flex justify-end gap-2">
            <flux:button :href="route('trips.index')" wire:navigate variant="ghost">Batal</flux:button>
            <flux:button type="submit" variant="primary">Simpan</flux:button>
        </div>
    </form>
</div>