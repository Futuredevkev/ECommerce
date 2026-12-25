<?php

namespace Webkul\Food\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Webkul\Checkout\Repositories\CartRepository;
use Webkul\Food\Modifiers;
use Webkul\Product\Repositories\ProductRepository;

class DishChoicesController
{
    /**
     * List the extras of a dish for an order taken in the panel, with the stock of that order's channel.
     */
    public function __invoke(int $cartId, int $productId, CartRepository $carts, ProductRepository $products, Modifiers $modifiers): JsonResponse
    {
        $cart = $carts->findOrFail($cartId);

        $product = $products->findOneWhere(['id' => $productId, 'type' => 'dish']);

        abort_unless($product, 404);

        $groups = $modifiers->forDisplay($product->id, $cart->channel_id)->map(fn ($group) => [
            'id' => $group->id,
            'name' => $group->name,
            'minimum' => $group->minimum,
            'maximum' => $group->maximum,
            'choices' => array_map(fn ($choice) => [
                'id' => $choice['id'],
                'label' => $choice['label'],
                'price' => core()->formatBasePrice($choice['price']),
                'active' => (bool) $choice['active'],
                'removable' => ! empty($choice['removable']),
                'requires_choice' => $choice['requires_choice'] ?? null,
            ], $group->choices),
        ]);

        return new JsonResponse(['data' => $groups->values()]);
    }
}
