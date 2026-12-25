<?php

namespace Webkul\Stripe\Payment;

use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Stripe\Checkout\Session;
use Stripe\Coupon;
use Stripe\Event;
use Stripe\Exception\SignatureVerificationException;
use Stripe\HttpClient\CurlClient;
use Stripe\Stripe as BaseStripe;
use Stripe\Webhook;
use Webkul\Checkout\Contracts\Cart as CartContract;
use Webkul\Checkout\Facades\Cart;
use Webkul\Payment\Contracts\CheckoutReservations;
use Webkul\Payment\Payment\Payment;
use Webkul\Sales\Contracts\Order;

class Stripe extends Payment
{
    /**
     * Seconds to wait for a connection to Stripe.
     */
    protected const CONNECT_TIMEOUT = 5;

    /**
     * Seconds to wait for Stripe to answer a request.
     */
    protected const TIMEOUT = 20;

    /**
     * Payment method code.
     *
     * @var string
     */
    protected $code = 'stripe';

    /**
     * Get redirect URL for Stripe payment.
     *
     * @return string
     */
    public function getRedirectUrl()
    {
        if (
            $this->hasReservationSupport()
            && ($cart = Cart::getCart())
            && app(CheckoutReservations::class)->applies($cart)
        ) {
            return $this->reservedRedirectUrl($cart->id);
        }

        return route('stripe.standard.redirect');
    }

    /**
     * Whether a module that reserves orders before payment is registered in this installation.
     */
    public function hasReservationSupport(): bool
    {
        return app()->bound(CheckoutReservations::class);
    }

    /**
     * Bind approval from native checkout to this cart before a GET can reserve it.
     */
    public function reservedRedirectUrl(int $cartId, ?string $buyNow = null): string
    {
        $parameters = ['cart' => $cartId];
        $signed = URL::temporarySignedRoute('stripe.standard.redirect', now()->addMinutes(10), $parameters);

        return $buyNow === null ? $signed : $signed.'&buy_now='.urlencode($buyNow);
    }

    /**
     * Check if payment method is available.
     *
     * @return bool
     */
    public function isAvailable()
    {
        return parent::isAvailable()
            && $this->hasValidCredentials();
    }

    /**
     * Get payment method title.
     *
     * @return string
     */
    public function getTitle()
    {
        return $this->getConfigData('title') ?? trans('stripe::app.title');
    }

    /**
     * Get payment method description.
     *
     * @return string
     */
    public function getDescription()
    {
        return $this->getConfigData('description') ?? trans('stripe::app.description');
    }

    /**
     * Get payment method image.
     *
     * @return string
     */
    public function getImage()
    {
        $url = $this->getConfigData('image');

        return $url ? Storage::url($url) : bagisto_asset('images/stripe.png', 'shop');
    }

    /**
     * Get Stripe API key.
     *
     * @return string|null
     */
    public function getApiKey()
    {
        $isSandbox = $this->getConfigData('sandbox');

        return $isSandbox
            ? $this->getConfigData('api_test_key')
            : $this->getConfigData('api_key');
    }

    /**
     * Get Stripe publishable key.
     *
     * @return string|null
     */
    public function getPublishableKey()
    {
        $isSandbox = $this->getConfigData('sandbox');

        return $isSandbox
            ? $this->getConfigData('api_test_publishable_key')
            : $this->getConfigData('api_publishable_key');
    }

    /**
     * Check if required credentials are configured.
     *
     * @return bool
     */
    public function hasValidCredentials()
    {
        $isSandbox = $this->getConfigData('sandbox');

        if ($isSandbox) {
            return $this->getConfigData('api_test_key')
                && $this->getConfigData('api_test_publishable_key');
        }

        return $this->getConfigData('api_key')
            && $this->getConfigData('api_publishable_key');
    }

    /**
     * Create Stripe Checkout Session.
     *
     * @return Session
     */
    public function createCheckoutSession($cart = null)
    {
        if (! $cart) {
            $cart = Cart::getCart();
        }

        $this->connect($this->getApiKey());

        [$lineItems, $discount] = $this->matchTotal($cart, $this->prepareLineItems($cart));

        $parameters = [
            'payment_method_types' => ['card'],
            'line_items' => $lineItems,
            'mode' => 'payment',
            'success_url' => route('stripe.payment.success').'?session_id={CHECKOUT_SESSION_ID}',
            'cancel_url' => route('stripe.payment.cancel').'?session_id={CHECKOUT_SESSION_ID}',
            'metadata' => [
                'cart_id' => $cart->id,
                'base_grand_total' => (string) $cart->base_grand_total,
            ],
        ];

        if ($coupon = $this->prepareDiscount($discount)) {
            $parameters['discounts'] = [['coupon' => $coupon->id]];
        }

        return Session::create($parameters);
    }

    /**
     * Require a configured webhook before redirecting an order with reserved resources.
     */
    public function supportsReservation(string $channel): bool
    {
        $prefix = $this->channelSetting('sandbox', $channel) ? 'test_' : '';
        $key = $this->channelSetting($prefix === '' ? 'api_key' : 'api_test_key', $channel);
        $secret = $this->channelSetting('webhook_'.$prefix.'secret', $channel);

        return filled($key) && filled($secret);
    }

    /**
     * Charge the exact persisted base total, including all Bagisto discounts and fees.
     */
    public function createReservedSession(Order $order, int $expiresAt): Session
    {
        $this->useChannelKey($order->channel->code);

        return Session::create([
            'payment_method_types' => ['card'],
            'mode' => 'payment',
            'expires_at' => $expiresAt,
            'success_url' => route('stripe.payment.success').'?session_id={CHECKOUT_SESSION_ID}',
            'cancel_url' => URL::temporarySignedRoute('stripe.payment.cancel', now()->addDay(), ['order' => $order->id]),
            'metadata' => [
                'food_order_id' => (string) $order->id,
                'food_channel' => $order->channel->code,
            ],
            'line_items' => [[
                'price_data' => [
                    'currency' => strtolower($order->base_currency_code),
                    'product_data' => ['name' => trans('shop::app.checkout.onepage.index.checkout').' #'.$order->increment_id],
                    'unit_amount' => $this->reservedAmount($order),
                ],
                'quantity' => 1,
            ]],
        ], ['idempotency_key' => 'bagisto-food-'.(string) Str::uuid()]);
    }

    /**
     * Read an existing reservation session in its own channel's Stripe account.
     */
    public function reservedSession(Order $order): Session
    {
        $this->useChannelKey($order->channel->code);

        return Session::retrieve($order->payment->additional['checkout_reference']);
    }

    /**
     * Calculate the Stripe charge from the stored order currency and total.
     */
    public function reservedAmount(Order $order): int
    {
        return (int) round((float) $order->base_grand_total * $this->currencyFactor($order->base_currency_code));
    }

    /**
     * Match the actual checkout amount and currency before redirecting or recording a payment.
     */
    public function matchesCart(CartContract $cart, object $session): bool
    {
        $currency = $cart->base_currency_code;

        return ($session->currency ?? null) === strtolower($currency)
            && ($session->amount_total ?? null) === (int) round((float) $cart->base_grand_total * $this->currencyFactor($currency));
    }

    /**
     * Retrieve and validate Stripe checkout session.
     *
     * @param  string  $sessionId
     * @return Session|false
     */
    public function retrieveCheckoutSession($sessionId)
    {
        try {
            $this->connect($this->getApiKey());

            $session = Session::retrieve($sessionId);

            return $session->payment_status === 'paid' ? $session : false;
        } catch (\Exception) {
            return false;
        }
    }

    /**
     * Find the checkout session a payment intent was taken through, or nothing when no checkout took it.
     */
    public function findCheckoutSession(string $paymentIntentId): ?Session
    {
        $this->connect($this->getApiKey());

        return Session::all([
            'payment_intent' => $paymentIntentId,
            'limit' => 1,
        ])->first();
    }

    /**
     * Get the signing secret of the webhook endpoint for the configured mode.
     */
    public function getWebhookSecret(): ?string
    {
        return $this->getConfigData('sandbox')
            ? $this->getConfigData('webhook_test_secret')
            : $this->getConfigData('webhook_secret');
    }

    /**
     * Read a webhook event, or nothing when no secret is set or Stripe did not sign it with that secret.
     */
    public function constructWebhookEvent(string $payload, ?string $signature, ?string $channel = null): ?Event
    {
        $secret = $channel === null
            ? $this->getWebhookSecret()
            : $this->channelSetting($this->channelSetting('sandbox', $channel) ? 'webhook_test_secret' : 'webhook_secret', $channel);

        if (
            empty($secret)
            || empty($signature)
        ) {
            return null;
        }

        try {
            return Webhook::constructEvent($payload, $signature, $secret);
        } catch (\UnexpectedValueException|SignatureVerificationException) {
            return null;
        }
    }

    /**
     * Convert an amount in a currency's smallest unit, as Stripe reports it, back to the currency itself.
     */
    public function fromStripeAmount(int $amount, string $currencyCode): float
    {
        return $amount / $this->currencyFactor($currencyCode);
    }

    /**
     * The amount and currency a session was paid at, or nothing when it took no money.
     *
     * @return array{amount: float, currency: string}|null
     */
    public function paidAmount(object $session): ?array
    {
        if (
            ($session->payment_status ?? null) !== 'paid'
            || empty($session->amount_total)
            || empty($session->currency)
        ) {
            return null;
        }

        return [
            'amount' => $this->fromStripeAmount((int) $session->amount_total, $session->currency),
            'currency' => $session->currency,
        ];
    }

    /**
     * Read gateway settings for the order's channel.
     */
    protected function channelSetting(string $key, string $channel): mixed
    {
        return core()->getConfigData('sales.payment_methods.stripe.'.$key, $channel);
    }

    /**
     * Select the secret key for the channel receiving payment.
     */
    protected function useChannelKey(string $channel): void
    {
        $this->connect($this->channelSetting(
            $this->channelSetting('sandbox', $channel) ? 'api_test_key' : 'api_key',
            $channel,
        ));
    }

    /**
     * Use a secret key and give up on Stripe well before the customer or a checkout lock does.
     */
    protected function connect(?string $key): void
    {
        BaseStripe::setApiKey($key);

        CurlClient::instance()->setConnectTimeout(self::CONNECT_TIMEOUT)->setTimeout(self::TIMEOUT);
    }

    /**
     * Share the same currency scale across checkout, settlement, refunds and disputes.
     */
    private function currencyFactor(string $code): int
    {
        $code = strtoupper($code);
        $currency = $code === core()->getBaseCurrencyCode()
            ? core()->getBaseCurrency()
            : core()->getAllCurrencies()->firstWhere('code', $code);

        return 10 ** (in_array($code, ['ISK', 'UGX'], true) ? 2 : ($currency?->decimal ?? 2));
    }

    /**
     * The amount expressed in the base currency's smallest unit, which may still carry a fraction of one.
     */
    private function minorUnits(float $amount): float
    {
        return $amount * $this->currencyFactor(core()->getBaseCurrencyCode());
    }

    /**
     * Convert an amount to a whole unit of the base currency's smallest unit, as Stripe charges it; a
     * zero-decimal currency is unchanged.
     */
    private function formatAmount(float $amount): int
    {
        return (int) round($this->minorUnits($amount));
    }

    /**
     * Convert an amount to a whole unit of the base currency's smallest unit as the decimal string a line
     * is priced at, since Stripe Checkout refuses a line priced at a fraction of the smallest unit.
     */
    private function formatDecimalAmount(float $amount): string
    {
        return sprintf('%.4F', round($this->minorUnits($amount)));
    }

    /**
     * Whether an amount already lands on a whole unit of the base currency's smallest unit, so its line
     * keeps its quantity rather than collapsing to a row total that avoids losing a unit per piece.
     */
    private function isWholeMinorUnit(float $amount): bool
    {
        $minorUnits = $this->minorUnits($amount);

        return abs($minorUnits - round($minorUnits)) < 0.00001;
    }

    /**
     * Prepare line items for Stripe Checkout.
     *
     * @return array
     */
    private function prepareLineItems($cart)
    {
        $lineItems = [];

        foreach ($cart->items as $item) {
            $wholeUnitPrice = $this->isWholeMinorUnit($item->base_price);

            $lineItems[] = [
                'price_data' => [
                    'currency' => strtolower(core()->getBaseCurrencyCode()),

                    'product_data' => [
                        'name' => $item->product->name,
                    ],

                    'unit_amount_decimal' => $this->formatDecimalAmount($wholeUnitPrice ? $item->base_price : $item->base_total),
                ],

                'quantity' => $wholeUnitPrice ? $item->quantity : 1,
            ];
        }

        if ($cart->base_shipping_amount > 0) {
            $lineItems[] = [
                'price_data' => [
                    'currency' => strtolower(core()->getBaseCurrencyCode()),

                    'product_data' => [
                        'name' => trans('stripe::app.line-items.shipping'),
                    ],

                    'unit_amount_decimal' => $this->formatDecimalAmount($cart->base_shipping_amount),
                ],

                'quantity' => 1,
            ];
        }

        if ($cart->base_tax_total > 0) {
            $lineItems[] = [
                'price_data' => [
                    'currency' => strtolower(core()->getBaseCurrencyCode()),

                    'product_data' => [
                        'name' => trans('stripe::app.line-items.tax'),
                    ],

                    'unit_amount_decimal' => $this->formatDecimalAmount($cart->base_tax_total),
                ],

                'quantity' => 1,
            ];
        }

        return $lineItems;
    }

    /**
     * Absorb the smallest units lost by rounding each line apart from the cart's total, in the discount when there is
     * one. A wider gap is not rounding, so it is left for the check that follows to refuse.
     *
     * @return array{array, int}
     */
    private function matchTotal($cart, array $lineItems): array
    {
        $discount = $this->formatAmount($cart->base_discount_amount);

        $charged = array_sum(array_map($this->lineAmount(...), $lineItems)) - $discount;

        $difference = $this->formatAmount($cart->base_grand_total) - $charged;

        if (
            $difference === 0
            || abs($difference) > count($lineItems) + 1
        ) {
            return [$lineItems, $discount];
        }

        if ($discount > max(0, $difference)) {
            return [$lineItems, $discount - $difference];
        }

        foreach (array_reverse($lineItems, true) as $key => $lineItem) {
            $amount = $this->lineAmount($lineItem) + $difference;

            if ($amount > 0) {
                $lineItems[$key]['price_data']['unit_amount_decimal'] = sprintf('%.4F', $amount);
                $lineItems[$key]['quantity'] = 1;

                break;
            }
        }

        return [$lineItems, $discount];
    }

    /**
     * What Stripe charges for a line, in the base currency's smallest unit.
     */
    private function lineAmount(array $lineItem): int
    {
        return (int) round((float) $lineItem['price_data']['unit_amount_decimal'] * $lineItem['quantity']);
    }

    /**
     * Prepare a single-use coupon for the discount, so Stripe charges the total the order is placed at.
     */
    private function prepareDiscount(int $amount): ?Coupon
    {
        if ($amount <= 0) {
            return null;
        }

        return Coupon::create([
            'name' => trans('stripe::app.line-items.discount'),
            'amount_off' => $amount,
            'currency' => strtolower(core()->getBaseCurrencyCode()),
            'duration' => 'once',
            'max_redemptions' => 1,
        ]);
    }
}
