<?php

namespace Webkul\Omnibus\Repositories;

use Carbon\Carbon;
use Webkul\Core\Eloquent\Repository;
use Webkul\Omnibus\Contracts\OmnibusPrice;

class OmnibusPriceRepository extends Repository
{
    /**
     * Specify model class name.
     */
    public function model(): string
    {
        return OmnibusPrice::class;
    }

    /**
     * Get the latest price snapshot for a product within a channel and currency.
     */
    public function getLatestByProductIdAndChannel(int $productId, int $channelId, string $currencyCode)
    {
        return $this->model
            ->where('product_id', $productId)
            ->where('channel_id', $channelId)
            ->where('currency_code', $currencyCode)
            ->orderBy('recorded_at', 'desc')
            ->first();
    }

    /**
     * Get the lowest price the given products had during the lookback window before the promotion began, or
     * before today. A snapshot stays in force until the next one of its product.
     */
    public function getLowestPrice(array $productIds, int $channelId, string $currencyCode, $promoStartDate = null): ?float
    {
        $end = Carbon::now()->min(Carbon::parse($promoStartDate ?? 'now'));
        $start = $end->copy()->subDays(config('omnibus.snapshots.lookback_days'));

        $minPrice = $this->model
            ->whereIn('product_id', $productIds)
            ->where('channel_id', $channelId)
            ->where('currency_code', $currencyCode)
            ->where('recorded_at', '<', $end->toDateTimeString())
            ->orderBy('recorded_at')
            ->get(['product_id', 'price', 'recorded_at'])
            ->groupBy('product_id')
            ->flatMap(function ($snapshots) use ($start) {
                [$before, $during] = $snapshots->partition(fn ($snapshot) => $snapshot->recorded_at->lt($start));

                return $during->push(...$before->take(-1))->pluck('price');
            })
            ->min();

        return $minPrice !== null ? (float) $minPrice : null;
    }

    /**
     * Delete the snapshots older than a date, except the price each product still had on it.
     */
    public function deleteBefore(Carbon $date): void
    {
        $table = $this->model->getTable();

        $this->model->newQuery()
            ->where('recorded_at', '<', $date)
            ->whereExists(fn ($query) => $query->from($table.' as newer')
                ->whereColumn('newer.product_id', $table.'.product_id')
                ->whereColumn('newer.channel_id', $table.'.channel_id')
                ->whereColumn('newer.currency_code', $table.'.currency_code')
                ->whereColumn('newer.recorded_at', '>', $table.'.recorded_at')
                ->where('newer.recorded_at', '<', $date))
            ->select('id')
            ->chunkById(500, fn ($snapshots) => $this->model->newQuery()->whereKey($snapshots->modelKeys())->delete());
    }
}
