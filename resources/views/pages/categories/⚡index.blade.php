<?php

use App\Models\Category;
use Flux\Flux;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Kategori')] class extends Component {
    public ?int $editingId = null;
    public string $name = '';

    #[Computed]
    public function categories()
    {
        return Category::withCount('products')->orderBy('name')->get();
    }

    public function create(): void
    {
        $this->reset('editingId', 'name');
        $this->resetValidation();
        Flux::modal('category-form')->show();
    }

    public function edit(int $id): void
    {
        $category = Category::findOrFail($id);
        $this->editingId = $category->id;
        $this->name = $category->name;
        $this->resetValidation();
        Flux::modal('category-form')->show();
    }

    public function save(): void
    {
        $data = $this->validate([
            'name' => ['required', 'string', 'max:100', Rule::unique('categories', 'name')->ignore($this->editingId)],
        ], [
            'required' => ':attribute wajib diisi.',
            'unique' => ':attribute sudah ada.',
            'max' => ':attribute maksimal :max karakter.',
        ], ['name' => 'Nama kategori']);

        if ($this->editingId) {
            Category::findOrFail($this->editingId)->update($data);
        } else {
            Category::create($data);
        }

        Flux::modal('category-form')->close();
        session()->flash('status', 'Kategori disimpan.');
    }

    public function delete(int $id): void
    {
        $category = Category::withCount('products')->findOrFail($id);

        if ($category->products_count > 0) {
            session()->flash('error', "Kategori \"{$category->name}\" masih dipakai {$category->products_count} produk.");
            return;
        }

        $category->delete();
        session()->flash('status', 'Kategori dihapus.');
    }
};
?>

<div class="mx-auto w-full max-w-3xl space-y-6">
    <div class="flex items-center justify-between">
        <flux:heading size="xl">Kategori</flux:heading>
        <flux:button variant="primary" icon="plus" wire:click="create">Tambah</flux:button>
    </div>

    @if (session('status'))
        <div class="rounded-lg bg-green-50 px-4 py-3 text-sm text-green-800 dark:bg-green-950 dark:text-green-200">{{ session('status') }}</div>
    @endif
    @if (session('error'))
        <div class="rounded-lg bg-red-50 px-4 py-3 text-sm text-red-800 dark:bg-red-950 dark:text-red-200">{{ session('error') }}</div>
    @endif

    <div class="divide-y divide-zinc-200 rounded-xl border border-zinc-200 dark:divide-zinc-700 dark:border-zinc-700">
        @forelse ($this->categories as $category)
            <div wire:key="cat-{{ $category->id }}" class="flex items-center justify-between gap-3 px-4 py-3">
                <div>
                    <div class="font-medium">{{ $category->name }}</div>
                    <div class="text-sm text-zinc-500">{{ $category->products_count }} produk</div>
                </div>
                <div class="flex gap-1">
                    <flux:button size="sm" icon="pencil-square" wire:click="edit({{ $category->id }})" aria-label="Ubah" />
                    <flux:button size="sm" variant="ghost" icon="trash"
                        wire:click="delete({{ $category->id }})"
                        wire:confirm="Hapus kategori ini?" aria-label="Hapus" />
                </div>
            </div>
        @empty
            <div class="px-4 py-8 text-center text-zinc-500">Belum ada kategori.</div>
        @endforelse
    </div>

    <flux:modal name="category-form" class="w-full max-w-md">
        <form wire:submit="save" class="space-y-6">
            <flux:heading size="lg">{{ $editingId ? 'Ubah kategori' : 'Tambah kategori' }}</flux:heading>
            <flux:input wire:model="name" label="Nama kategori" autofocus />
            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost">Batal</flux:button></flux:modal.close>
                <flux:button type="submit" variant="primary">Simpan</flux:button>
            </div>
        </form>
    </flux:modal>
</div>