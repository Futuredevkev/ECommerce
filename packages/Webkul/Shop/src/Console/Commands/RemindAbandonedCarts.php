<?php

namespace Webkul\Shop\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Mail;
use Throwable;
use Webkul\Checkout\Repositories\CartRepository;
use Webkul\Shop\Mail\Customer\AbandonedCartReminder;

class RemindAbandonedCarts extends Command
{
    /**
     * The name and signature of the console command.
     */
    protected $signature = 'cart:remind-abandoned';

    /**
     * The console command description.
     */
    protected $description = 'Email subscribed customers once about the products left in their cart';

    /**
     * Remind the customers of every channel that has the reminder on.
     */
    public function handle(CartRepository $carts): int
    {
        foreach (core()->getAllChannels() as $channel) {
            if (! core()->getConfigData('sales.checkout.abandoned_cart.active', $channel->code)) {
                continue;
            }

            $hours = max(1, (int) core()->getConfigData('sales.checkout.abandoned_cart.hours', $channel->code));

            foreach ($carts->abandoned($channel->id, now()->subHours($hours)) as $cart) {
                if (! $carts->claimReminder($cart->id)) {
                    continue;
                }

                try {
                    Mail::queue((new AbandonedCartReminder($cart))->locale($channel->default_locale->code));
                } catch (Throwable $exception) {
                    report($exception);
                }
            }
        }

        return self::SUCCESS;
    }
}
