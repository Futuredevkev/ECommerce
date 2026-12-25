<?php

namespace Webkul\Food;

use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\URL;
use Webkul\Core\Contracts\Channel;
use Webkul\Food\Repositories\MealReservationRepository;
use Webkul\Sales\Contracts\Order;

class Fulfillment
{
    /**
     * Carrier alias shared by pickup and delivery.
     */
    public const CARRIER = 'meal';

    /**
     * A restaurant accepts orders up to this many calendar days ahead.
     */
    public const ADVANCE_DAYS = 3;

    /**
     * Payments that can follow order and capacity confirmation.
     */
    public const PAYMENT_METHODS = ['cashondelivery', 'moneytransfer'];

    /**
     * Create the fulfillment service.
     */
    public function __construct(protected MealReservationRepository $reservations) {}

    /**
     * Determine whether the channel reserves food fulfillment.
     */
    public function enabled(string $channel): bool
    {
        return (bool) $this->setting($channel, 'active');
    }

    /**
     * Open inventory on a food channel while respecting explicit store selections.
     */
    public function inventoryChannel(): Channel
    {
        $current = core()->getRequestedChannel();

        if (
            request()->filled('channel')
            || $this->enabled($current->code)
        ) {
            return $current;
        }

        return core()->getAllChannels()->first(fn ($channel) => $this->enabled($channel->code)) ?? $current;
    }

    /**
     * Show restaurant tools for administrators managing at least one enabled channel.
     */
    public static function availableToAdmin(): bool
    {
        return core()->getAllChannels()->contains(fn ($channel) => app(self::class)->enabled($channel->code));
    }

    /**
     * Mixed stores retain ordinary delivery and payments unless this basket includes food.
     */
    public function serves(string $channel, iterable $items): bool
    {
        return $this->enabled($channel)
            && (! $this->setting($channel, 'mixed') || collect($items)->contains('type', 'dish'));
    }

    /**
     * Use the existing offline methods and gateways with a registered reservation flow.
     */
    public function allowsPayment(string $method, string $channel, ?string $shippingMethod = null): bool
    {
        return in_array($method, self::PAYMENT_METHODS, true)
            || event('food.checkout.payment.supports_reservation', [$method, $channel, $shippingMethod], true) === true;
    }

    /**
     * Return the eligible modes with their pre-tax fees in the base currency.
     */
    public function modes(string $channel, array $address, float $subtotal): array
    {
        $modes = [];

        if ($this->setting($channel, 'pickup')) {
            $modes['pickup'] = 0.0;
        }

        [$fee, $minimum] = $this->deliveryRate($channel, $address);

        if (
            $this->setting($channel, 'delivery')
            && $this->validMoney($fee)
            && $this->validMoney($minimum)
            && $subtotal >= (float) $minimum
        ) {
            $modes['delivery'] = (float) $fee;
        }

        return $modes;
    }

    /**
     * Get available start times after removing the slots already filled.
     */
    public function available(int $channelId, string $channel, int $dishes = 0): Collection
    {
        $slots = $this->schedule($channel);

        if ($slots->isEmpty()) {
            return $slots;
        }

        $used = $this->reservations->occupancy($channelId, $slots->first(), $slots->last());
        $capacity = $this->capacity($channel);

        $free = $slots->filter(fn ($slot) => $used->get($slot->timestamp, 0) < $capacity);

        if (! $limit = $this->dishCapacity($channel)) {
            return $free;
        }

        $load = $this->reservations->occupancy($channelId, $slots->first(), $slots->last(), true);

        return $free->filter(fn ($slot) => $load->get($slot->timestamp, 0) + max($dishes, 1) <= $limit);
    }

    /**
     * Whether a slot still has room for an order, given the dishes of each reservation it holds.
     */
    public function fits(string $channel, Collection $booked, int $dishes): bool
    {
        $limit = $this->dishCapacity($channel);

        return $booked->count() < $this->capacity($channel)
            && (! $limit || $booked->sum() + $dishes <= $limit);
    }

    /**
     * The dishes the kitchen prepares per slot, or zero when only orders are limited.
     */
    public function dishCapacity(string $channel): int
    {
        return max(0, (int) $this->setting($channel, 'dish_capacity'));
    }

    /**
     * The portions an ingredient has to drop to before the store is warned.
     */
    public function lowStock(string $channel): int
    {
        return max(0, (int) ($this->setting($channel, 'low_stock_limit') ?? 5));
    }

    /**
     * Whether customers are emailed as their meal advances.
     */
    public function notifiesCustomer(string $channel): bool
    {
        return (bool) $this->setting($channel, 'notify_status');
    }

    /**
     * Get a specific start time only if it remains in the channel's schedule.
     */
    public function slot(string $channel, int $timestamp): ?CarbonImmutable
    {
        return $this->schedule($channel)->get($timestamp);
    }

    /**
     * Return the order capacity shared by pickup and delivery in each slot.
     */
    public function capacity(string $channel): int
    {
        $value = filter_var($this->setting($channel, 'capacity'), FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 1, 'max_range' => 1000],
        ]);

        return $value ?: 0;
    }

    /**
     * Create a shipping method code that can be validated without session state.
     */
    public function method(string $mode, CarbonImmutable $slot): string
    {
        return self::CARRIER.'_'.$mode.'_'.$slot->timestamp;
    }

    /**
     * Read a saved fulfillment selection.
     */
    public function selection(?string $method): ?array
    {
        if (! preg_match('/\Ameal_(pickup|delivery)_([0-9]{1,12})\z/', $method ?? '', $match)) {
            return null;
        }

        return [$match[1], (int) $match[2]];
    }

    /**
     * A signed link to follow an order without an account, on the address configured for its store.
     */
    public function statusUrl(Order $order): string
    {
        return rtrim(core()->getStoreAddress($order->channel), '/')
            .URL::signedRoute('shop.meal_status', ['orderId' => $order->id], absolute: false);
    }

    /**
     * The time zone the channel opens and closes in.
     */
    public function timezone(string $channel): string
    {
        return core()->getAllChannels()->firstWhere('code', $channel)?->timezone ?: config('app.timezone');
    }

    /**
     * Generate the channel's local schedule with stable UTC identifiers, starting on the previous day so a
     * range that runs past midnight is still open.
     */
    protected function schedule(string $channel): Collection
    {
        $minutes = (int) $this->setting($channel, 'slot_minutes');
        $slots = collect();

        if (! in_array($minutes, [15, 30, 60], true)) {
            return $slots;
        }

        $now = CarbonImmutable::now($this->timezone($channel));
        $weekly = $this->weeklyHours($channel);
        $special = $this->specialDates($channel);

        for ($offset = -1; $offset < self::ADVANCE_DAYS; $offset++) {
            $day = $now->startOfDay()->addDays($offset);

            foreach ($special[$day->toDateString()] ?? $weekly[$day->dayOfWeekIso] ?? [] as [$opens, $closes]) {
                $end = $day->addDays($closes < $opens ? 1 : 0)->setTimeFromTimeString($closes);

                for ($slot = $day->setTimeFromTimeString($opens); $slot->addRealMinutes($minutes)->lte($end); $slot = $slot->addRealMinutes($minutes)) {
                    if ($slot->gte($now->addMinutes(15))) {
                        $slots->put($slot->timestamp, $slot);
                    }
                }
            }
        }

        return $slots->sortKeys();
    }

    /**
     * Read the opening ranges of each weekday, from the detailed hours or else from the single range.
     */
    protected function weeklyHours(string $channel): array
    {
        $rows = $this->rows($channel, 'weekly_hours') ?: [[
            (string) $this->setting($channel, 'days'),
            (string) $this->setting($channel, 'opening_time'),
            (string) $this->setting($channel, 'closing_time'),
        ]];
        $hours = [];

        foreach ($rows as [$days, $opens, $closes]) {
            if (! $this->validRange($opens, $closes)) {
                continue;
            }

            foreach (explode(',', $days) as $day) {
                $hours[(int) $day][] = [$opens, $closes];
            }
        }

        return $hours;
    }

    /**
     * Read the dates that replace the weekly hours; a date without ranges stays closed.
     */
    protected function specialDates(string $channel): array
    {
        $dates = [];

        foreach ($this->rows($channel, 'special_dates') as [$date, $opens, $closes]) {
            $dates[$date] ??= [];

            if ($this->validRange($opens, $closes)) {
                $dates[$date][] = [$opens, $closes];
            }
        }

        return $dates;
    }

    /**
     * Split a setting stored as one record of three values per line.
     */
    protected function rows(string $channel, string $field): array
    {
        return collect(preg_split('/\R/', (string) $this->setting($channel, $field)))
            ->map(fn ($line) => array_map('trim', explode(';', $line)))
            ->filter(fn ($row) => count($row) === 3)
            ->values()
            ->all();
    }

    /**
     * Whether two times describe a range, which may close after midnight.
     */
    protected function validRange(string $opens, string $closes): bool
    {
        $time = '/\A(?:[01]\d|2[0-3]):[0-5]\d\z/';

        return preg_match($time, $opens)
            && preg_match($time, $closes)
            && $opens !== $closes;
    }

    /**
     * Resolve the first matching local tariff, then the general delivery area.
     */
    protected function deliveryRate(string $channel, array $address): array
    {
        $country = strtoupper((string) ($address['country'] ?? ''));
        $postcode = preg_replace('/\s+/', '', strtoupper((string) ($address['postcode'] ?? '')));

        if ($country === '' || $postcode === '') {
            return [null, null];
        }

        foreach (preg_split('/\R/', (string) $this->setting($channel, 'delivery_zones')) as $zone) {
            $row = array_map('trim', explode(';', $zone));

            if (count($row) !== 4) {
                continue;
            }

            [$zoneCountry, $patterns, $fee, $minimum] = $row;

            if (strtoupper($zoneCountry) === $country && $this->matchesPostcode($patterns, $postcode)) {
                return [$fee, $minimum];
            }
        }

        if (
            $country === strtoupper(trim((string) $this->setting($channel, 'country')))
            && $this->matchesPostcode((string) $this->setting($channel, 'postcodes'), $postcode)
        ) {
            return [$this->setting($channel, 'delivery_fee'), $this->setting($channel, 'delivery_minimum')];
        }

        return [null, null];
    }

    /**
     * Match one postcode to exact values and prefixes ending in a wildcard.
     */
    protected function matchesPostcode(string $configured, string $postcode): bool
    {
        $patterns = preg_split('/[\s,]+/', strtoupper($configured), -1, PREG_SPLIT_NO_EMPTY);

        foreach ($patterns as $pattern) {
            if ($pattern === $postcode) {
                return true;
            }

            if (
                strlen($pattern) > 1
                && str_ends_with($pattern, '*')
                && str_starts_with($postcode, substr($pattern, 0, -1))
            ) {
                return true;
            }
        }

        return false;
    }

    /**
     * Validate a monetary value against the application's base currency precision.
     */
    protected function validMoney(mixed $value): bool
    {
        return is_scalar($value) && preg_match('/\A\d{1,8}(?:\.\d{1,4})?\z/', (string) $value);
    }

    /**
     * Read the given channel's carrier setting.
     */
    protected function setting(string $channel, string $field): mixed
    {
        return core()->getConfigData('sales.carriers.meal.'.$field, $channel);
    }
}
