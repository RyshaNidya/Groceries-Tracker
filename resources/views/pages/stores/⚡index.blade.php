<?php

use App\Models\Store;
use Flux\Flux;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Toko')] class extends Component {
    public ?int $editingId = null;
    public string $name = '';
    public string $branch = '';
    public string $type = 'supermarket';
    public bool $isActive = true;

    #[Computed]
    public function types(): array
    {
        return [
            'supermarket' => 'Supermarket',
            'minimarket' => 'Minimarket',
            'pasar' => 'Pasar',
            'online' => 'Online',
            'lainnya' => 'Lainnya',
        ];
    }

    #[Computed]
    public function stores()
    {
        return Store::withCount('trips')->orderByDesc('is_active')->orderBy('name')->orderBy('branch')->get();
    }

    public function create(): void
    {
        $this->reset('editingId', 'name', 'branch');
        $this->type = 'supermarket';
        $this->isActive = true;
        $this->resetValidation();
        Flux::modal('store-form')->show();
    }

    public function edit(int $id): void
    {
        $store = Store::findOrFail($id);
        $this->editingId = $store->id;
        $this->name = $store->name;
        $this->branch = $store->branch ?? '';
        $this->type = $store->type;
        $this->isActive = $store->is_active;
        $this->resetValidation();
        Flux::modal('store-form')->show();
    }

    public function save(): void
    {
        $branch = trim($this->branch) ?: null;

        $this->validate([
            'name' => [
                'required', 'string', 'max:100',
                Rule::unique('stores', 'name')
                    ->where(fn ($q) => $q->where('branch', $branch))
                    ->ignore($this->editingId),
            ],
            'branch' => ['nullable', 'string', 'max:100'],
            'type' => ['required', Rule::in(array_keys($this->types))],
            'isActive' => ['boolean'],
        ], [
            'required' => ':attribute wajib diisi.',
            'unique' => 'Toko dengan nama dan cabang ini sudah ada.',
            'max' => ':attribute maksimal :max karakter.',
            'in' => ':attribute tidak valid.',
        ], ['name' => 'Nama toko', 'branch' => 'Cabang', 'type' => 'Jenis toko']);

        $data = [
            'name' => trim($this->name),
            'branch' => $branch,
            'type' => $this->type,
            'is_active' => $this->isActive,
        ];

        if ($this->editingId) {
            Store::findOrFail($this->editingId)->update($data);
        } else {
            Store::create($data);
        }

        Flux::modal('store-form')->close();
        session()->flash('status', 'Toko disimpan.');
    }

    public function delete(int $id): void
    {
        $store = Store::withCount('trips')->findOrFail($id);

        if ($store->trips_count > 0) {
            session()->flash('error', "Toko \"{$store->full_name}\" punya {$store->trips_count} riwayat belanja. Nonaktifkan saja, jangan dihapus.");
            return;
        }

        $store->delete();
        session()->flash('status', 'Toko dihapus.');
    }
};
?>

<div class="mx-auto w-full max-w-3xl space-y-6">
    <div class="flex items-center justify-between">
        <flux:heading size="xl">Toko</flux:heading>
        <flux:button variant="primary" icon="plus" wire:click="create">Tambah</flux:button>
    </div>

    @if (session('status'))
        <div class="rounded-lg bg-green-50 px-4 py-3 text-sm text-green-800 dark:bg-green-950 dark:text-green-200">{{ session('status') }}</div>
    @endif
    @if (session('error'))
        <div class="rounded-lg bg-red-50 px-4 py-3 text-sm text-red-800 dark:bg-red-950 dark:text-red-200">{{ session('error') }}</div>
    @endif

    <div class="divide-y divide-zinc-200 rounded-xl border border-zinc-200 dark:divide-zinc-700 dark:border-zinc-700">
        @forelse ($this->stores as $store)
            <div wire:key="store-{{ $store->id }}" class="flex items-center justify-between gap-3 px-4 py-3 {{ $store->is_active ? '' : 'opacity-60' }}">
                <div>
                    <div class="font-medium">{{ $store->full_name }}</div>
                    <div class="flex items-center gap-2 text-sm text-zinc-500">
                        <span>{{ $this->types[$store->type] ?? $store->type }}</span>
                        <span>·</span>
                        <span>{{ $store->trips_count }} belanja</span>
                        @unless ($store->is_active)
                            <flux:badge size="sm">Nonaktif</flux:badge>
                        @endunless
                    </div>
                </div>
                <div class="flex gap-1">
                    <flux:button size="sm" icon="pencil-square" wire:click="edit({{ $store->id }})" aria-label="Ubah" />
                    <flux:button size="sm" variant="ghost" icon="trash"
                        wire:click="delete({{ $store->id }})"
                        wire:confirm="Hapus toko ini?" aria-label="Hapus" />
                </div>
            </div>
        @empty
            <div class="px-4 py-8 text-center text-zinc-500">Belum ada toko. Tambahkan toko tempat kamu biasa belanja.</div>
        @endforelse
    </div>

    <flux:modal name="store-form" class="w-full max-w-md">
        <form wire:submit="save" class="space-y-6">
            <flux:heading size="lg">{{ $editingId ? 'Ubah toko' : 'Tambah toko' }}</flux:heading>
            <flux:input wire:model="name" label="Nama toko" placeholder="mis. Indomaret, Pasar Tradisional" autofocus />
            <flux:input wire:model="branch" label="Cabang / lokasi (opsional)" placeholder="mis. Jl. Mawar" />
            <flux:select wire:model="type" label="Jenis toko">
                @foreach ($this->types as $value => $label)
                    <option value="{{ $value }}">{{ $label }}</option>
                @endforeach
            </flux:select>
            <flux:switch wire:model="isActive" label="Toko aktif" description="Toko nonaktif tidak muncul di pilihan saat input belanja." />
            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost">Batal</flux:button></flux:modal.close>
                <flux:button type="submit" variant="primary">Simpan</flux:button>
            </div>
        </form>
    </flux:modal>
</div>