<?php

namespace App\Services;

use App\Models\StockIn;
use App\Models\TransaksiPenukaran;
use App\Models\WorkOrder;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

/**
 * Short document numbers that restart every month, such as TRX-202612-0001.
 */
class DocumentNumber
{
    /**
     * Run the callback, transaction included, while no other request can take a number.
     *
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     */
    public function reserve(Closure $callback): mixed
    {
        return Cache::lock('document-number', 30)->block(10, $callback);
    }

    public function exchange(): string
    {
        return $this->next(TransaksiPenukaran::class, 'nomor_transaksi', 'TRX');
    }

    public function stockIn(): string
    {
        return $this->next(StockIn::class, 'nomor_masuk', 'BM');
    }

    public function workOrder(): string
    {
        return $this->next(WorkOrder::class, 'nomor_wo', 'WO');
    }

    /**
     * @param  class-string<Model>  $model
     */
    private function next(string $model, string $column, string $code): string
    {
        $prefix = $code.'-'.now()->format('Ym').'-';
        $last = $model::query()
            ->where($column, 'like', $prefix.'%')
            ->orderByRaw("LENGTH($column) DESC")
            ->orderByDesc($column)
            ->value($column);

        return $prefix.str_pad((string) ((int) substr((string) $last, strlen($prefix)) + 1), 4, '0', STR_PAD_LEFT);
    }
}
