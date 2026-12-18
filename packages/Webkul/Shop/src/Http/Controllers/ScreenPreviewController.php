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

        if ($screen === 'checkout/cart/modifiers') {
            return view(PreviewStorefrontPage::SCREENS[$screen], [
                'item' => (object) ['id' => 0, 'name' => trans('food::app.dishes'), 'additional' => []],
                'groups' => collect([(object) [
                    'id' => 1,
                    'name' => trans('food::app.extras'),
                    'minimum' => 0,
                    'maximum' => 2,
                    'choices' => [['id' => 1, 'label' => trans('food::app.extras'), 'active' => true, 'price' => 0]],
                ]]),
            ]);
        }

        if (in_array($screen, ['checkout/cart/items', 'checkout/onepage'], true)) {
            return view('shop::'.PreviewStorefrontPage::SCREENS[$screen], [
                'cart' => null,
                'previewCart' => $this->previewCart(),
            ]);
        }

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
        ]);
    }

    /**
     * Supply a non-purchasable cart without fetching or modifying session items.
     */
    protected function previewCart(): array
    {
        $amount = core()->currency(10);
        $name = trans('admin::storefront.area-product');

        return [
            'is_guest' => true,
            'have_stockable_items' => true,
            'items_count' => 1,
            'items_qty' => 1,
            'formatted_sub_total' => $amount,
            'formatted_sub_total_incl_tax' => $amount,
            'formatted_grand_total' => $amount,
            'formatted_tax_total' => core()->currency(0),
            'formatted_shipping_amount' => core()->currency(0),
            'formatted_shipping_amount_incl_tax' => core()->currency(0),
            'items' => [[
                'id' => 0,
                'name' => $name,
                'product_url_key' => 'preview',
                'base_image' => ['small_image_url' => bagisto_asset('images/thank-you.png'), 'alt' => $name],
                'quantity' => 1,
                'can_change_qty' => true,
                'options' => [],
                'formatted_price' => $amount,
                'formatted_price_incl_tax' => $amount,
                'formatted_total' => $amount,
                'formatted_total_incl_tax' => $amount,
            ]],
        ];
    }
}
