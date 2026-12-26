<?php

namespace App\Services;

use App\Models\MasterBarang;
use DateInterval;
use DateTimeInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Cell\ErrorCell;
use OpenSpout\Common\Entity\Cell\FormulaCell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Reader\XLSX\Options;
use OpenSpout\Reader\XLSX\Reader;

/**
 * Compare an Excel list of items with the catalogue, and save the differences once they are approved.
 *
 * A cell that is left empty never changes anything, so an incomplete file cannot erase data.
 */
class BarangImport
{
    private const int MAX_ROWS = 2000;

    /** @var array<string, string> */
    public const array COLUMNS = [
        'kode_barang' => 'Kode Barang',
        'nama_barang' => 'Nama Barang',
        'part_number' => 'Part Number',
        'kategori' => 'Kategori',
        'satuan' => 'Satuan',
        'lokasi_rak' => 'Lokasi Rak',
        'spesifikasi' => 'Spesifikasi',
        'min_stok' => 'Batas Minimum',
        'stok_fisik' => 'Stok Fisik',
    ];

    /**
     * Other headings that mean the same column, such as those of the item export.
     *
     * @var array<string, string>
     */
    private const array ALIASES = ['batasminimumstok' => 'min_stok'];

    public function __construct(private readonly InventoryService $inventory) {}

    /**
     * Work out what saving the file would do to every row. The fingerprint changes when the outcome does.
     *
     * @return array{rows: list<array<string, mixed>>, counts: array{baru: int, ubah: int, tetap: int, salah: int}, fingerprint: string}
     *
     * @throws ValidationException
     */
    public function preview(string $path): array
    {
        $rows = $this->read($path);
        $items = MasterBarang::all()->keyBy(fn (MasterBarang $item) => mb_strtolower($item->kode_barang));
        $lines = [];
        foreach ($rows as $line => $row) {
            $lines[mb_strtolower($row['data']['kode_barang'] ?? '')][] = $line;
        }

        $result = [];
        foreach ($rows as $line => $row) {
            $code = mb_strtolower($row['data']['kode_barang'] ?? '');
            $twins = $code === '' ? [] : array_diff($lines[$code], [$line]);
            $result[] = ['baris' => $line, ...$this->compare($row['data'], $row['errors'], $twins, $items->get($code))];
        }

        return [
            'rows' => $result,
            'counts' => [...['baru' => 0, 'ubah' => 0, 'tetap' => 0, 'salah' => 0], ...array_count_values(array_column($result, 'status'))],
            'fingerprint' => sha1(json_encode($result, JSON_THROW_ON_ERROR)),
        ];
    }

    /**
     * Save the new and changed rows, provided that the outcome is still the one that was shown.
     *
     * @return array{baru: int, ubah: int, tetap: int, salah: int}
     *
     * @throws ValidationException
     */
    public function save(string $path, string $fingerprint, string $source, int $userId): array
    {
        return DB::transaction(function () use ($path, $fingerprint, $source, $userId) {
            $preview = $this->preview($path);
            if (! hash_equals($preview['fingerprint'], $fingerprint)) {
                throw ValidationException::withMessages([
                    'file' => 'Data barang berubah sejak pratinjau dibuat. Pratinjaunya sudah diperbarui, periksa lagi lalu simpan.',
                ]);
            }

            foreach ($preview['rows'] as $row) {
                if ($row['status'] === 'baru' || $row['status'] === 'ubah') {
                    $this->saveRow($row, $source, $userId);
                }
            }

            return $preview['counts'];
        });
    }

    /**
     * @param  array<string, mixed>  $row
     */
    private function saveRow(array $row, string $source, int $userId): void
    {
        $data = collect($row['data'])->except('stok_fisik')->all();

        if ($row['status'] === 'baru') {
            $item = MasterBarang::create($data)->refresh();
            $this->inventory->audit($userId, 'barang.created', $item, [...$data, 'file' => $source]);
        } else {
            $item = MasterBarang::whereKey($row['id'])->lockForUpdate()->firstOrFail();
            $this->inventory->updateAudited($userId, 'barang.updated', $item, collect($data)->except('kode_barang')->all());
        }

        $stock = $row['data']['stok_fisik'] ?? null;
        if ($stock !== null && (int) $stock !== $item->stok_ready) {
            $this->inventory->adjustStock([
                'master_barang_id' => $item->id,
                'stok_sebelum' => $row['stok_ready'],
                'stok_sesudah' => $stock,
                'jenis_penyesuaian' => 'opname',
                'alasan' => 'Impor Excel: '.$source,
            ], $userId);
        }
    }

    /**
     * @param  array<string, string>  $data
     * @param  list<string>  $errors
     * @param  array<int, int>  $twins  Other rows with the same code
     * @return array{status: string, id: ?int, kode: string, nama: string, stok_ready: int, data: array<string, string>, perubahan: list<array{label: string, lama: string, baru: string}>, errors: list<string>}
     */
    private function compare(array $data, array $errors, array $twins, ?MasterBarang $item): array
    {
        if ($twins) {
            $errors[] = 'Kode ini juga ada di baris '.implode(', ', $twins).'. Sisakan satu saja.';
        }
        if ($item && ! $item->aktif) {
            $errors[] = 'Barang ini nonaktif. Aktifkan dulu di Master Barang.';
        }

        $stockRules = ['integer', 'min:0', 'max:'.MasterBarang::MAX_STOCK];
        $validator = Validator::make($data, [
            'kode_barang' => ['required', 'string', 'max:100'],
            'nama_barang' => [$item ? 'sometimes' : 'required', 'string', 'max:255'],
            'part_number' => ['string', 'max:100'],
            'kategori' => ['string', 'max:100'],
            'satuan' => [$item ? 'sometimes' : 'required', 'string', 'max:50'],
            'lokasi_rak' => ['string', 'max:100'],
            'spesifikasi' => ['string', 'max:10000'],
            'min_stok' => $stockRules,
            'stok_fisik' => $stockRules,
        ], [], self::COLUMNS);
        $errors = [...$errors, ...$validator->errors()->all()];

        $changes = [];
        foreach ($item && ! $errors ? $data : [] as $field => $value) {
            $current = $field === 'stok_fisik' ? $item->stok_ready : $item->getAttribute($field);
            $isSame = is_int($current) ? $current === (int) $value : (string) $current === $value;
            if ($field !== 'kode_barang' && ! $isSame) {
                $changes[] = ['label' => $field === 'stok_fisik' ? 'Stok ready' : self::COLUMNS[$field], 'lama' => (string) $current, 'baru' => $value];
            }
        }

        return [
            'status' => match (true) {
                $errors !== [] => 'salah',
                $item === null => 'baru',
                $changes !== [] => 'ubah',
                default => 'tetap',
            },
            'id' => $item?->id,
            'kode' => $item?->kode_barang ?? $data['kode_barang'] ?? '',
            'nama' => $data['nama_barang'] ?? $item?->nama_barang ?? '',
            'stok_ready' => $item?->stok_ready ?? 0,
            'data' => $data,
            'perubahan' => $changes,
            'errors' => $errors,
        ];
    }

    /**
     * Read the filled cells of the first sheet, keyed by the row number that Excel shows.
     *
     * @return array<int, array{data: array<string, string>, errors: list<string>}>
     *
     * @throws ValidationException
     */
    private function read(string $path): array
    {
        $reader = new Reader(new Options(SHOULD_PRESERVE_EMPTY_ROWS: true));

        try {
            $reader->open($path);
            foreach ($reader->getSheetIterator() as $sheet) {
                return $this->readRows($sheet->getRowIterator());
            }
        } catch (ValidationException $exception) {
            throw $exception;
        } catch (\Throwable $exception) {
            report($exception);
            $this->refuse('File tidak bisa dibaca. Pastikan filenya Excel (.xlsx) dan tidak dikunci kata sandi.');
        } finally {
            $reader->close();
        }

        $this->refuse('File ini tidak berisi data.');
    }

    /**
     * @param  iterable<Row>  $sheet
     * @return array<int, array{data: array<string, string>, errors: list<string>}>
     *
     * @throws ValidationException
     */
    private function readRows(iterable $sheet): array
    {
        $columns = null;
        $rows = [];
        $line = 0;

        foreach ($sheet as $row) {
            $line++;
            if ($row->isEmpty()) {
                continue;
            }
            if ($columns === null) {
                $columns = $this->columns($row);

                continue;
            }

            $data = $errors = [];
            foreach ($columns as $index => $field) {
                $value = isset($row->cells[$index]) ? $this->text($row->cells[$index]) : '';
                if ($value === null) {
                    $errors[] = 'Kolom '.self::COLUMNS[$field].' tidak terbaca. Isi dengan teks atau angka biasa, bukan tanggal atau rumus yang salah.';
                } elseif ($value !== '' && $value !== '-') {
                    $data[$field] = $value;
                }
            }
            if ($data || $errors) {
                $rows[$line] = ['data' => $data, 'errors' => $errors];
            }
            if (count($rows) > self::MAX_ROWS) {
                $this->refuse('Satu file maksimal '.self::MAX_ROWS.' barang. Bagi menjadi beberapa file.');
            }
        }

        return $rows ?: $this->refuse('File ini tidak berisi data barang di bawah judul kolomnya.');
    }

    /**
     * Match the headings with the known columns, whatever their order, case, or spacing.
     *
     * @return array<int, string>
     *
     * @throws ValidationException
     */
    private function columns(Row $headings): array
    {
        $known = Collection::make(self::COLUMNS)->mapWithKeys(fn (string $label, string $field) => [$this->key($label) => $field])->all() + self::ALIASES;
        $columns = [];
        foreach ($headings->cells as $index => $cell) {
            $field = $known[$this->key($this->text($cell) ?? '')] ?? null;
            if ($field && ! in_array($field, $columns, true)) {
                $columns[$index] = $field;
            }
        }

        if (! in_array('kode_barang', $columns, true)) {
            $this->refuse('Kolom "Kode Barang" tidak ditemukan di baris pertama. Pakai template yang disediakan.');
        }

        return $columns;
    }

    private function key(string $heading): string
    {
        return preg_replace('/[^a-z]/', '', mb_strtolower($heading));
    }

    /**
     * Read a cell as people see it, or null when it holds a date, an error, or a formula without a saved result.
     */
    private function text(Cell $cell): ?string
    {
        $value = $cell instanceof FormulaCell ? $cell->getComputedValue() : $cell->getValue();

        return match (true) {
            $cell instanceof FormulaCell && $value === null, $cell instanceof ErrorCell, $value instanceof DateTimeInterface, $value instanceof DateInterval, is_array($value) => null,
            is_float($value) && floor($value) === $value && abs($value) < 1e15 => (string) (int) $value,
            default => preg_replace('/^[\s\x{00A0}]+|[\s\x{00A0}]+$/u', '', (string) $value),
        };
    }

    /**
     * @throws ValidationException
     */
    private function refuse(string $message): never
    {
        throw ValidationException::withMessages(['file' => $message]);
    }
}
