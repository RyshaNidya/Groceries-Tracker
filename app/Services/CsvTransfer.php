<?php

namespace App\Services;

use App\Models\Category;
use App\Models\Product;
use App\Models\Store;
use App\Models\Trip;
use App\Models\Unit;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CsvTransfer
{
    public const COLUMNS = [
        'id_belanja', 'tanggal', 'toko', 'cabang', 'jenis_toko', 'kategori', 'produk', 'merek',
        'jumlah', 'ukuran', 'satuan', 'total_harga', 'promo', 'harga_normal', 'catatan_belanja',
    ];

    private const REQUIRED = ['tanggal', 'toko', 'kategori', 'produk', 'jumlah', 'ukuran', 'satuan', 'total_harga'];

    private const TYPES = ['supermarket', 'minimarket', 'pasar', 'online', 'lainnya'];

    private const MAX_ERRORS = 100;

    public function export(): StreamedResponse
    {
        $filename = 'belanja-hemat-'.now()->format('Ymd-His').'.csv';

        return response()->streamDownload(function () {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // BOM supaya Excel membaca UTF-8
            fputcsv($out, self::COLUMNS, ';', '"', '');

            Trip::with([
                'store',
                'items' => fn ($q) => $q->orderBy('id'),
                'items.product.category',
                'items.unit',
            ])
                ->orderBy('shopped_at')->orderBy('id')
                ->chunk(200, function ($trips) use ($out) {
                    foreach ($trips as $trip) {
                        foreach ($trip->items as $item) {
                            fputcsv($out, [
                                $trip->id,
                                $trip->shopped_at->format('Y-m-d'),
                                $trip->store->name,
                                $trip->store->branch,
                                $trip->store->type,
                                $item->product->category->name,
                                $item->product->name,
                                $item->brand,
                                $this->plain($item->quantity),
                                $this->plain($item->size),
                                $item->unit->code,
                                $item->total_price,
                                $item->is_promo ? 1 : 0,
                                $item->normal_price,
                                $trip->note,
                            ], ';', '"', '');
                        }
                    }
                });

            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** @return array{groups: array, errors: array, stats: array} */
    public function parse(string $path): array
    {
        $fail = fn (string $msg) => ['groups' => [], 'errors' => [$msg], 'stats' => []];

        $handle = @fopen($path, 'r');
        if (! $handle) {
            return $fail('File tidak bisa dibaca.');
        }

        $firstLine = (string) fgets($handle);
        rewind($handle);
        $delimiter = substr_count($firstLine, ';') >= substr_count($firstLine, ',') ? ';' : ',';

        $header = fgetcsv($handle, 0, $delimiter, '"', '');
        if (! $header) {
            fclose($handle);

            return $fail('File kosong.');
        }

        $header = array_map(fn ($h) => mb_strtolower(trim(str_replace("\xEF\xBB\xBF", '', (string) $h))), $header);
        $missing = array_diff(self::REQUIRED, $header);
        if ($missing) {
            fclose($handle);

            return $fail('Kolom wajib tidak ditemukan: '.implode(', ', $missing).'.');
        }

        $units = Unit::all()->keyBy(fn ($u) => mb_strtolower($u->code));
        $dims = Product::all()->mapWithKeys(fn ($p) => [mb_strtolower($p->name) => $p->dimension->value])->all();

        $groups = [];
        $errors = [];
        $errorCount = 0;
        $line = 1;

        while (($cells = fgetcsv($handle, 0, $delimiter, '"', '')) !== false) {
            $line++;

            $row = [];
            foreach ($header as $i => $col) {
                $row[$col] = trim((string) ($cells[$i] ?? ''));
            }
            if (implode('', $row) === '') {
                continue;
            }

            $clean = $this->cleanRow($row, $units, $dims);

            if (is_string($clean)) {
                $errorCount++;
                if (count($errors) < self::MAX_ERRORS) {
                    $errors[] = "Baris $line: $clean";
                }

                continue;
            }

            $id = $row['id_belanja'] ?? '';
            $key = $id !== ''
                ? 'id:'.$id
                : 'auto:'.$clean['date'].'|'.mb_strtolower($clean['store']).'|'.mb_strtolower((string) $clean['branch']);

            $groups[$key] ??= [
                'date' => $clean['date'],
                'store' => $clean['store'],
                'branch' => $clean['branch'],
                'type' => $clean['type'],
                'note' => $clean['note'],
                'items' => [],
                'duplicate' => false,
            ];
            $groups[$key]['items'][] = $clean['item'];
        }

        fclose($handle);

        if ($errorCount > count($errors)) {
            $errors[] = '... dan '.($errorCount - count($errors)).' baris bermasalah lainnya.';
        }

        $groups = array_values($groups);
        $stats = $this->stats($groups); // harus dipanggil dulu, karena menandai duplikat pada $groups

        return ['groups' => $groups, 'errors' => $errors, 'stats' => $stats];
    }

    public function import(array $groups): array
    {
        return DB::transaction(function () use ($groups) {
            $units = Unit::all()->keyBy(fn ($u) => mb_strtolower($u->code));
            $result = ['trips' => 0, 'items' => 0, 'skipped' => 0];

            foreach ($groups as $g) {
                if ($g['duplicate']) {
                    $result['skipped']++;

                    continue;
                }

                $store = Store::firstOrCreate(
                    ['name' => $g['store'], 'branch' => $g['branch']],
                    ['type' => $g['type']],
                );

                $trip = Trip::create([
                    'store_id' => $store->id,
                    'shopped_at' => $g['date'],
                    'note' => $g['note'],
                ]);

                foreach ($g['items'] as $i) {
                    $unit = $units[mb_strtolower($i['unit'])];
                    $category = Category::firstOrCreate(['name' => $i['category']]);
                    $product = Product::firstOrCreate(
                        ['name' => $i['product']],
                        ['category_id' => $category->id, 'dimension' => $unit->dimension],
                    );

                    $trip->items()->create([
                        'product_id' => $product->id,
                        'brand' => $i['brand'],
                        'quantity' => $i['quantity'],
                        'size' => $i['size'],
                        'unit_id' => $unit->id,
                        'total_price' => $i['total'],
                        'is_promo' => $i['promo'],
                        'normal_price' => $i['normal'],
                    ]);

                    $result['items']++;
                }

                $result['trips']++;
            }

            return $result;
        });
    }

    private function stats(array &$groups): array
    {
        $lower = fn ($s) => mb_strtolower((string) $s);

        $stores = Store::all()->mapWithKeys(fn ($s) => [$lower($s->name).'|'.$lower($s->branch) => $s->id])->all();
        $categories = Category::pluck('id', 'name')->mapWithKeys(fn ($id, $n) => [$lower($n) => $id])->all();
        $products = Product::pluck('id', 'name')->mapWithKeys(fn ($id, $n) => [$lower($n) => $id])->all();

        $newStores = $newCategories = $newProducts = [];
        $items = 0;
        $duplicates = 0;

        foreach ($groups as &$g) {
            $storeKey = $lower($g['store']).'|'.$lower($g['branch']);
            $storeId = $stores[$storeKey] ?? null;

            if (! $storeId) {
                $newStores[$storeKey] = true;
            }

            foreach ($g['items'] as $i) {
                if (! isset($categories[$lower($i['category'])])) {
                    $newCategories[$lower($i['category'])] = true;
                }
                if (! isset($products[$lower($i['product'])])) {
                    $newProducts[$lower($i['product'])] = true;
                }
            }

            $items += count($g['items']);

            if ($storeId) {
                $sum = (int) array_sum(array_column($g['items'], 'total'));

                $g['duplicate'] = Trip::where('store_id', $storeId)
                    ->whereDate('shopped_at', $g['date'])
                    ->withCount('items')
                    ->withSum('items', 'total_price')
                    ->get()
                    ->contains(fn ($t) => (int) $t->items_count === count($g['items']) && (int) $t->items_sum_total_price === $sum);
            }

            if ($g['duplicate']) {
                $duplicates++;
            }
        }
        unset($g);

        return [
            'trips' => count($groups),
            'items' => $items,
            'duplicates' => $duplicates,
            'new_stores' => count($newStores),
            'new_categories' => count($newCategories),
            'new_products' => count($newProducts),
        ];
    }

    /** @return array|string array = baris bersih, string = pesan error */
    private function cleanRow(array $row, $units, array &$dims): array|string
    {
        $date = $this->date($row['tanggal']);
        if (! $date) {
            return 'tanggal tidak valid (pakai format 2026-11-28).';
        }
        if ($date > now()->toDateString()) {
            return 'tanggal di masa depan.';
        }

        $store = $row['toko'];
        $branch = ($row['cabang'] ?? '') !== '' ? $row['cabang'] : null;
        $category = $row['kategori'];
        $product = $row['produk'];

        if ($store === '' || $category === '' || $product === '') {
            return 'toko, kategori, atau produk kosong.';
        }
        if (mb_strlen($store) > 100 || mb_strlen((string) $branch) > 100 || mb_strlen($category) > 100 || mb_strlen($product) > 150) {
            return 'teks terlalu panjang.';
        }

        $unit = $units->get(mb_strtolower($row['satuan']));
        if (! $unit) {
            return 'satuan "'.$row['satuan'].'" tidak dikenal.';
        }

        $qty = $this->decimal($row['jumlah']);
        if ($qty === null || $qty <= 0 || $qty > 100000) {
            return 'jumlah tidak valid.';
        }

        $size = $this->decimal($row['ukuran']);
        if ($size === null || $size <= 0 || $size > 10000000) {
            return 'ukuran tidak valid.';
        }

        $total = $this->money($row['total_harga']);
        if ($total === null || $total < 1 || $total > 1000000000) {
            return 'total_harga tidak valid.';
        }

        $pk = mb_strtolower($product);
        if (isset($dims[$pk]) && $dims[$pk] !== $unit->dimension->value) {
            return 'satuan '.$unit->code.' tidak cocok dengan jenis produk "'.$product.'".';
        }
        $dims[$pk] = $unit->dimension->value;

        $promo = in_array(mb_strtolower($row['promo'] ?? ''), ['1', 'ya', 'y', 'true', 'yes'], true);
        $normal = ($row['harga_normal'] ?? '') !== '' ? $this->money($row['harga_normal']) : null;
        if (! $promo || $normal === null || $normal < $total) {
            $normal = null;
        }

        $type = mb_strtolower($row['jenis_toko'] ?? '');
        $note = $row['catatan_belanja'] ?? '';
        $brand = $row['merek'] ?? '';

        return [
            'date' => $date,
            'store' => $store,
            'branch' => $branch,
            'type' => in_array($type, self::TYPES, true) ? $type : 'supermarket',
            'note' => $note !== '' ? mb_substr($note, 0, 500) : null,
            'item' => [
                'category' => $category,
                'product' => $product,
                'brand' => $brand !== '' ? mb_substr($brand, 0, 100) : null,
                'quantity' => $qty,
                'size' => $size,
                'unit' => $unit->code,
                'total' => $total,
                'promo' => $promo,
                'normal' => $normal,
            ],
        ];
    }

    private function date(string $value): ?string
    {
        foreach (['Y-m-d', 'd/m/Y', 'd-m-Y'] as $format) {
            try {
                $d = Carbon::createFromFormat('!'.$format, $value);
            } catch (\Throwable) {
                continue;
            }

            if ($d && $d->format($format) === $value) {
                return $d->toDateString();
            }
        }

        return null;
    }

    /** Titik atau koma dibaca sebagai desimal */
    private function decimal(string $value): ?float
    {
        $value = str_replace(' ', '', $value);

        return preg_match('/^\d+(?:[.,]\d+)?$/', $value) ? (float) str_replace(',', '.', $value) : null;
    }

    /** Menerima 70000, 70000.00, 70.000, Rp70.000 */
    private function money(string $value): ?int
    {
        $value = preg_replace('/^rp\.?/i', '', str_replace(' ', '', $value));

        if (preg_match('/^\d{1,3}(?:[.,]\d{3})+$/', $value)) {
            return (int) preg_replace('/\D/', '', $value);
        }

        return preg_match('/^\d+(?:[.,]0+)?$/', $value) ? (int) $value : null;
    }

    private function plain(float|int|string $value): string
    {
        return rtrim(rtrim(number_format((float) $value, 3, '.', ''), '0'), '.');
    }
}