<?php

use App\Models\Budget;
use App\Models\Category;
use App\Models\TripItem;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Budget')] class extends Component {
    public string $overall = '';
    public array $perCategory = [];

    public function mount(): void
    {
        $this->overall = (string) (Budget::whereNull('category_id')->value('amount') ?? '');
        $saved = Budget::whereNotNull('category_id')->pluck('amount', 'category_id');

        foreach (Category::orderBy('name')->get() as $category) {
            $this->perCategory[$category->id] = (string) ($saved[$category->id] ?? '');
        }
    }

    #[Computed]
    public function categories()
    {
        return Category::orderBy('name')->get();
    }

    /** Pengeluaran bulan ini */
    #[Computed]
    public function current(): array
    {
        $items = TripItem::with('product')
            ->whereHas('trip', fn ($q) => $q->whereBetween('shopped_at', [
                now()->startOfMonth()->toDateString(),
                now()->endOfMonth()->toDateString(),
            ]))
            ->get();

        return [
            'total' => (int) $items->sum('total_price'),
            'cat' => $items->groupBy(fn ($i) => $i->product->category_id)->map(fn ($g) => (int) $g->sum('total_price'))->all(),
        ];
    }

    /** Rata-rata per bulan dari 3 bulan penuh terakhir (selalu dibagi 3) */
    #[Computed]
    public function history(): array
    {
        $from = now()->startOfMonth()->subMonthsNoOverflow(3)->toDateString();
        $to = now()->startOfMonth()->subDay()->toDateString();

        $items = TripItem::with('product')
            ->whereHas('trip', fn ($q) => $q->whereBetween('shopped_at', [$from, $to]))
            ->get();

        return [
            'total' => intdiv((int) $items->sum('total_price'), 3),
            'cat' => $items->groupBy(fn ($i) => $i->product->category_id)->map(fn ($g) => intdiv((int) $g->sum('total_price'), 3))->all(),
        ];
    }

    public function save(): void
    {
        $this->validate([
            'overall' => ['nullable', 'integer', 'min:1', 'max:100000000000'],
            'perCategory.*' => ['nullable', 'integer', 'min:1', 'max:100000000000'],
        ], [
            'integer' => ':attribute harus bilangan bulat (tanpa titik/koma).',
            'min' => ':attribute minimal 1.',
            'max' => ':attribute terlalu besar.',
        ], [
            'overall' => 'Budget total',
            'perCategory.*' => 'Budget kategori',
        ]);

        $total = trim($this->overall);
        $row = Budget::whereNull('category_id')->first();

        if ($total === '') {
            $row?->delete();
        } else {
            ($row ?? new Budget)->fill(['amount' => (int) $total])->save();
        }

        $validIds = Category::pluck('id')->all();

        foreach ($this->perCategory as $categoryId => $value) {
            if (! in_array((int) $categoryId, $validIds, true)) {
                continue;
            }

            if (trim((string) $value) === '') {
                Budget::where('category_id', (int) $categoryId)->delete();
            } else {
                Budget::updateOrCreate(['category_id' => (int) $categoryId], ['amount' => (int) $value]);
            }
        }

        session()->flash('status', 'Budget disimpan.');
    }
};
?>

@php $rupiah = fn ($v) => \App\Support\Fmt::rupiah($v); @endphp

<div class="mx-auto w-full max-w-3xl space-y-6">
    <form wire:submit="save" class="space-y-6">
        <div class="flex items-center justify-between gap-3">
            <div>
                <flux:heading size="xl">Budget bulanan</flux:heading>
                <div class="text-sm text-zinc-500">Kosongkan kolom untuk tidak memakai budget di bagian itu.</div>
            </div>
            <flux:button type="submit" variant="primary">Simpan</flux:button>
        </div>

        @if (session('status'))
            <div class="rounded-lg bg-green-50 px-4 py-3 text-sm text-green-800 dark:bg-green-950 dark:text-green-200">{{ session('status') }}</div>
        @endif

        <div class="space-y-2 rounded-xl border border-zinc-200 p-4 dark:border-zinc-700">
            <flux:input wire:model="overall" type="number" step="1" inputmode="numeric" label="Total semua belanja per bulan (Rp)" />
            <div class="text-xs text-zinc-500">
                Bulan ini: {{ $rupiah($this->current['total']) }}
                · rata-rata 3 bulan terakhir: {{ $rupiah($this->history['total']) }}
            </div>
        </div>

        <div class="space-y-3">
            <flux:heading size="lg">Per kategori</flux:heading>

            @foreach ($this->categories as $category)
                <div wire:key="bc-{{ $category->id }}" class="space-y-2 rounded-xl border border-zinc-200 p-4 dark:border-zinc-700">
                    <flux:input wire:model="perCategory.{{ $category->id }}" type="number" step="1" inputmode="numeric" label="{{ $category->name }} (Rp)" />
                    <div class="text-xs text-zinc-500">
                        Bulan ini: {{ $rupiah($this->current['cat'][$category->id] ?? 0) }}
                        · rata-rata 3 bulan terakhir: {{ $rupiah($this->history['cat'][$category->id] ?? 0) }}
                    </div>
                </div>
            @endforeach
        </div>
    </form>
</div>