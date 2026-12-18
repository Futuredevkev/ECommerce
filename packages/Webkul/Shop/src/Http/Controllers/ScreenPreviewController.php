<?php

namespace Webkul\Shop\Http\Controllers;

use Illuminate\View\View;
use Webkul\Sales\Models\OrderProxy;
use Webkul\Shop\Http\Middleware\PreviewStorefrontPage;

class ScreenPreviewController extends Controller
{
    /**
     * Supply anonymous fixtures without entering a live customer or payment flow.
     */
    public function __invoke(string $screen): View
    {
        abort_unless(
            request()->attributes->get(PreviewStorefrontPage::class)
            && isset(PreviewStorefrontPage::SCREENS[$screen]),
            404
        );

        $model = OrderProxy::modelClass();
        $order = (new $model)->forceFill([
            'id' => 0,
            'increment_id' => 'DEMO',
            'created_at' => now(),
            'status' => 'completed',
            'order_currency_code' => core()->getCurrentCurrencyCode(),
            'total_qty_ordered' => 0,
            'grand_total' => 0,
            'grand_total_invoiced' => 0,
            'grand_total_refunded' => 0,
            'sub_total' => 0,
            'sub_total_incl_tax' => 0,
            'tax_amount' => 0,
            'shipping_amount' => 0,
            'shipping_amount_incl_tax' => 0,
        ])->setRelations([
            'items' => collect(),
            'invoices' => collect(),
            'refunds' => collect(),
            'shipments' => collect(),
            'channel' => core()->getCurrentChannel(),
            'shipping_address' => null,
            'billing_address' => null,
            'payment' => (object) ['method' => 'cashondelivery'],
        ]);

        return view('shop::'.PreviewStorefrontPage::SCREENS[$screen], [
            'token' => 'preview',
            'formUrl' => '#',
            'order' => $order,
            'withdrawal' => (object) [
                'order' => $order,
                'order_id' => 0,
                'uuid' => '00000000-0000-0000-0000-000000000000',
                'status' => 'received',
                'customer_email' => 'preview@example.test',
                'received_at' => now(),
                'reason_text' => null,
                'confirmation_error' => null,
                'confirmation_sent_at' => null,
                'refunded_at' => null,
                'declined_at' => null,
                'declined_reason' => null,
            ],
            'rma' => (object) ['id' => 0, 'order_id' => 0, 'created_at' => now(), 'images' => collect(), 'item' => null],
            'rmaStatus' => (object) ['color' => '#334155', 'title' => 'Demo'],
            'isExpired' => true,
            'customer' => (object) [
                'first_name' => 'Alex',
                'last_name' => 'Demo',
                'email' => 'preview@example.test',
                'gender' => null,
                'phone' => null,
                'image_url' => null,
                'date_of_birth' => null,
                'subscribed_to_news_letter' => false,
            ],
            'reviews' => collect(),
            'cart' => null,
        ]);
    }
}
