<?php

namespace Webkul\Food;

use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Webkul\Core\Contracts\Channel;
use Webkul\Food\Repositories\MealReservationRepository;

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
    public function available(int $channelId, string $channel): Collection
    {
        $slots = $this->schedule($channel);

        if ($slots->isEmpty()) {
            return $slots;
        }

        $used = $this->reservations->occupancy($channelId, $slots->first(), $slots->last());
        $capacity = $this->capacity($channel);

        return $slots->filter(fn ($slot) => $used->get($slot->timestamp, 0) < $capacity);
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
     * Generate the channel's local schedule with stable UTC identifiers.
     */
    protected function schedule(string $channel): Collection
    {
        $open = (string) $this->setting($channel, 'opening_time');
        $close = (string) $this->setting($channel, 'closing_time');
        $days = explode(',', (string) $this->setting($channel, 'days'));
        $slotMinutes = (int) $this->setting($channel, 'slot_minutes');
        $now = CarbonImmutable::now(config('app.timezone'));

        if (
            ! preg_match('/\A(?:[01]\d|2[0-3]):[0-5]\d\z/', $open)
            || ! preg_match('/\A(?:[01]\d|2[0-3]):[0-5]\d\z/', $close)
            || $close <= $open
            || ! in_array($slotMinutes, [15, 30, 60], true)
        ) {
            return collect();
        }

        $slots = collect();

        for ($offset = 0; $offset < self::ADVANCE_DAYS; $offset++) {
            $day = $now->startOfDay()->addDays($offset);

            if (! in_array((string) $day->dayOfWeekIso, array_map('trim', $days), true)) {
                continue;
            }

            $start = $day->setTimeFromTimeString($open);
            $end = $day->setTimeFromTimeString($close);

            for ($slot = $start; $slot->addRealMinutes($slotMinutes)->lte($end); $slot = $slot->addRealMinutes($slotMinutes)) {
                if ($slot->gte($now->addMinutes(15))) {
                    $slots->put($slot->timestamp, $slot);
                }
            }
        }

        return $slots;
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
