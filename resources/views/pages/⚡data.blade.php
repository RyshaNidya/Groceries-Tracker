<?php

use App\Models\Trip;
use App\Models\TripItem;
use App\Services\CsvTransfer;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithFileUploads;

new #[Title('Data & Backup')] class extends Component {
    use WithFileUploads;

    public $file = null;
    public ?array $preview = null;
    public ?array $result = null;

    #[Computed]
    public function counts(): array
    {
        return ['trips' => Trip::count(), 'items' => TripItem::count()];
    }

    public function updatedFile(): void
    {
        $this->preview = null;
        $this->result = null;
    }

    private function validateFile(): void
    {
        $this->validate(
            ['file' => ['required', 'file', 'max:10240', 'extensions:csv,txt']],
            [
                'file.required' => 'Pilih file CSV dulu.',
                'file.max' => 'File maksimal 10 MB.',
                'file.extensions' => 'File harus berformat .csv.',
            ],
        );
    }

    public function check(): void
    {
        $this->validateFile();

        $parsed = app(CsvTransfer::class)->parse($this->file->getRealPath());

        $this->result = null;
        $this->preview = [
            'stats' => $parsed['stats'],
            'errors' => array_slice($parsed['errors'], 0, 20),
            'has_errors' => count($parsed['errors']) > 0,
        ];
    }

    public function import(): void
    {
        $this->validateFile();

        $service = app(CsvTransfer::class);
        $parsed = $service->parse($this->file->getRealPath());

        if ($parsed['errors']) {
            $this->preview = [
                'stats' => $parsed['stats'],
                'errors' => array_slice($parsed['errors'], 0, 20),
                'has_errors' => true,
            ];

            return;
        }

        $this->result = $service->import($parsed['groups']);
        $this->reset('file', 'preview');
        unset($this->counts);
    }
};
?>

<div class="mx-auto w-full max-w-3xl space-y-6">
    <flux:heading size="xl">Data & backup</flux:heading>

    {{-- Ekspor --}}
    <div class="space-y-3 rounded-xl border border-zinc-200 p-4 dark:border-zinc-700">
        <flux:heading size="lg">Unduh data</flux:heading>
        <div class="text-sm text-zinc-500">
            Saat ini tersimpan {{ $this->counts['trips'] }} belanja dengan {{ $this->counts['items'] }} item.
            File CSV berisi semua belanja. Tidak termasuk: toko/produk yang belum pernah dipakai belanja, budget, dan daftar belanja.
            Unduh secara rutin (misalnya tiap bulan) dan simpan di tempat lain.
        </div>
        <flux:button icon="arrow-down-tray" :href="route('data.export')">Unduh CSV</flux:button>
    </div>

    {{-- Impor --}}
    <div class="space-y-4 rounded-xl border border-zinc-200 p-4 dark:border-zinc-700">
        <flux:heading size="lg">Impor / pulihkan data</flux:heading>
        <div class="text-sm text-zinc-500">
            Pakai file hasil unduhan di atas. Belanja yang sudah ada (toko, tanggal, jumlah item, dan total sama) otomatis dilewati,
            jadi aman diimpor ulang. Pada kolom jumlah dan ukuran, titik atau koma dibaca sebagai desimal.
        </div>

        @if ($result)
            <div class="rounded-lg bg-green-50 px-4 py-3 text-sm text-green-800 dark:bg-green-950 dark:text-green-200">
                Selesai: {{ $result['trips'] }} belanja ({{ $result['items'] }} item) diimpor,
                {{ $result['skipped'] }} dilewati karena sudah ada.
            </div>
        @endif

        <flux:input type="file" wire:model="file" accept=".csv,text/csv" label="File CSV" />
        <div wire:loading wire:target="file" class="text-sm text-zinc-500">Mengunggah...</div>
        @error('file') <div class="text-sm text-red-600">{{ $message }}</div> @enderror

        <flux:button wire:click="check" :disabled="! $file">Periksa file</flux:button>

        @if ($preview)
            @php $st = $preview['stats']; @endphp

            @if (! empty($st))
                <div class="space-y-1 rounded-lg bg-zinc-100 px-4 py-3 text-sm dark:bg-zinc-800">
                    <div>{{ $st['trips'] }} belanja, {{ $st['items'] }} item</div>
                    <div>{{ $st['duplicates'] }} belanja sudah ada (akan dilewati)</div>
                    <div>
                        Baru dibuat: {{ $st['new_stores'] }} toko, {{ $st['new_categories'] }} kategori, {{ $st['new_products'] }} produk
                    </div>
                </div>
            @endif

            @if ($preview['has_errors'])
                <div class="space-y-1 rounded-lg bg-red-50 px-4 py-3 text-sm text-red-800 dark:bg-red-950 dark:text-red-200">
                    <div class="font-medium">Perbaiki dulu sebelum mengimpor:</div>
                    @foreach ($preview['errors'] as $error)
                        <div>{{ $error }}</div>
                    @endforeach
                </div>
            @elseif (! empty($st) && $st['trips'] - $st['duplicates'] > 0)
                <flux:button variant="primary" wire:click="import" wire:loading.attr="disabled" wire:target="import">
                    Impor {{ $st['trips'] - $st['duplicates'] }} belanja
                </flux:button>
            @else
                <div class="text-sm text-zinc-500">Tidak ada belanja baru untuk diimpor.</div>
            @endif
        @endif
    </div>
</div>