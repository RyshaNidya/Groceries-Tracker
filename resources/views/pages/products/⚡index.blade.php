<?php

use App\Enums\Dimension;
use App\Models\Category;
use App\Models\Product;
use App\Models\Unit;
use Flux\Flux;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

new #[Title('Produk')] class extends Component {
    use WithPagination;

    public string $search = '';
    public string $filterCategory = '';

    public ?int $editingId = null;
    public string $name = '';
    public string $categoryId = '';
    public string $dimension = 'weight';
    public string $defaultUnitId = '';

    #[Computed]
    public function dimensions(): array
    {
        return [
            'weight' => 'Berat (kg, g)',
            'volume' => 'Volume (liter, ml)',
            'count' => 'Hitungan (pcs, butir, ikat, lusin)',
        ];
    }

    #[Computed]
    public function categories()
    {
        return Category::orderBy('name')->get();
    }

    #[Computed]
    public function units()
    {
        return Unit::where('dimension', $this->dimension)->orderByDesc('factor')->get();
    }

    #[Computed]
    public function products()
    {
        return Product::with(['category', 'defaultUnit'])
            ->withCount('tripItems')
            ->when($this->search !== '', fn ($q) => $q->where('name', 'like', '%'.$this->search.'%'))
            ->when($this->filterCategory !== '', fn ($q) => $q->where('category_id', $this->filterCategory))
            ->orderBy('name')
            ->paginate(15);
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedFilterCategory(): void
    {
        $this->resetPage();
    }

    public function updatedDimension(): void
    {
        $this->defaultUnitId = '';
    }

    public function create(): void
    {
        $this->reset('editingId', 'name', 'categoryId', 'defaultUnitId');
        $this->dimension = 'weight';
        $this->resetValidation();
        Flux::modal('product-form')->show();
    }

    public function edit(int $id): void
    {
        $product = Product::findOrFail($id);
        $this->editingId = $product->id;
        $this->name = $product->name;
        $this->categoryId = (string) $product->category_id;
        $this->dimension = $product->dimension->value;
        $this->defaultUnitId = (string) ($product->default_unit_id ?? '');
        $this->resetValidation();
        Flux::modal('product-form')->show();
    }

    public function save(): void
    {
        $this->validate([
            'name' => ['required', 'string', 'max:150', Rule::unique('products', 'name')->ignore($this->editingId)],
            'categoryId' => ['required', Rule::exists('categories', 'id')],
            'dimension' => ['required', Rule::enum(Dimension::class)],
            'defaultUnitId' => ['nullable', Rule::exists('units', 'id')->where('dimension', $this->dimension)],
        ], [
            'required' => ':attribute wajib diisi.',
            'unique' => ':attribute sudah ada.',
            'max' => ':attribute maksimal :max karakter.',
            'exists' => ':attribute tidak valid.',
            'enum' => ':attribute tidak valid.',
        ], [
            'name' => 'Nama produk',
            'categoryId' => 'Kategori',
            'dimension' => 'Jenis satuan',
            'defaultUnitId' => 'Satuan default',
        ]);

        if ($this->editingId) {
            $product = Product::withCount('tripItems')->findOrFail($this->editingId);

            if ($product->trip_items_count > 0 && $product->dimension->value !== $this->dimension) {
                $this->addError('dimension', 'Jenis satuan tidak bisa diubah karena produk sudah punya riwayat belanja.');
                return;
            }
        } else {
            $product = new Product;
        }

        $product->fill([
            'name' => trim($this->name),
            'category_id' => (int) $this->categoryId,
            'dimension' => $this->dimension,
            'default_unit_id' => $this->defaultUnitId !== '' ? (int) $this->defaultUnitId : null,
        ])->save();

        Flux::modal('product-form')->close();
        session()->flash('status', 'Produk disimpan.');
    }

    public function delete(int $id): void
    {
        $product = Product::withCount('tripItems')->findOrFail($id);

        if ($product->trip_items_count > 0) {
            session()->flash('error', "Produk \"{$product->name}\" sudah dipakai di {$product->trip_items_count} catatan belanja, tidak bisa dihapus.");
            return;
        }

        $product->delete();
        session()->flash('status', 'Produk dihapus.');
    }
};
?>

<div class="mx-auto w-full max-w-3xl space-y-6">
    <div class="flex items-center justify-between">
        <flux:heading size="xl">Produk</flux:heading>
        <flux:button variant="primary" icon="plus" wire:click="create">Tambah</flux:button>
    </div>

    @if (session('status'))
        <div class="rounded-lg bg-green-50 px-4 py-3 text-sm text-green-800 dark:bg-green-950 dark:text-green-200">{{ session('status') }}</div>
    @endif
    @if (session('error'))
        <div class="rounded-lg bg-red-50 px-4 py-3 text-sm text-red-800 dark:bg-red-950 dark:text-red-200">{{ session('error') }}</div>
    @endif

    <div class="grid gap-3 sm:grid-cols-2">
        <flux:input wire:model.live.debounce.300ms="search" icon="magnifying-glass" placeholder="Cari produk..." />
        <flux:select wire:model.live="filterCategory">
            <option value="">Semua kategori</option>
            @foreach ($this->categories as $category)
                <option value="{{ $category->id }}">{{ $category->name }}</option>
            @endforeach
        </flux:select>
    </div>

    <div class="divide-y divide-zinc-200 rounded-xl border border-zinc-200 dark:divide-zinc-700 dark:border-zinc-700">
        @forelse ($this->products as $product)
            <div wire:key="prod-{{ $product->id }}" class="flex items-center justify-between gap-3 px-4 py-3">
                <div>
                    <div class="font-medium">{{ $product->name }}</div>
                    <div class="flex flex-wrap items-center gap-x-2 text-sm text-zinc-500">
                        <span>{{ $product->category->name }}</span>
                        <span>·</span>
                        <span>dibandingkan per {{ $product->dimension->standardLabel() }}</span>
                        <span>·</span>
                        <span>{{ $product->trip_items_count }}x dibeli</span>
                    </div>
                </div>
                <div class="flex gap-1">
                    <flux:button size="sm" icon="pencil-square" wire:click="edit({{ $product->id }})" aria-label="Ubah" />
                    <flux:button size="sm" variant="ghost" icon="trash"
                        wire:click="delete({{ $product->id }})"
                        wire:confirm="Hapus produk ini?" aria-label="Hapus" />
                </div>
            </div>
        @empty
            <div class="px-4 py-8 text-center text-zinc-500">Tidak ada produk.</div>
        @endforelse
    </div>

    {{ $this->products->links() }}

    <flux:modal name="product-form" class="w-full max-w-md">
        <form wire:submit="save" class="space-y-6">
            <flux:heading size="lg">{{ $editingId ? 'Ubah produk' : 'Tambah produk' }}</flux:heading>

            <flux:input wire:model="name" label="Nama produk" placeholder="mis. Beras, Telur ayam, Minyak goreng" autofocus />

            <flux:select wire:model="categoryId" label="Kategori">
                <option value="">Pilih kategori...</option>
                @foreach ($this->categories as $category)
                    <option value="{{ $category->id }}">{{ $category->name }}</option>
                @endforeach
            </flux:select>

            <flux:select wire:model.live="dimension" label="Jenis satuan">
                @foreach ($this->dimensions as $value => $label)
                    <option value="{{ $value }}">{{ $label }}</option>
                @endforeach
            </flux:select>

            <flux:select wire:model="defaultUnitId" label="Satuan default (opsional)">
                <option value="">Tanpa default</option>
                @foreach ($this->units as $unit)
                    <option value="{{ $unit->id }}">{{ $unit->name }} ({{ $unit->code }})</option>
                @endforeach
            </flux:select>

            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost">Batal</flux:button></flux:modal.close>
                <flux:button type="submit" variant="primary">Simpan</flux:button>
            </div>
        </form>
    </flux:modal>
</div>