<?php

namespace Webkul\Food\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Webkul\Checkout\Contracts\CartItem;
use Webkul\Checkout\Facades\Cart;
use Webkul\Checkout\Repositories\CartItemRepository;
use Webkul\Food\Exceptions\FulfillmentUnavailable;
use Webkul\Food\Fulfillment;
use Webkul\Food\Modifiers;
use Webkul\Shipping\Facades\Shipping;

class CartModifierController
{
    /**
     * Show the current choices for a dish belonging to this shopper's cart.
     */
    public function edit(int $itemId, Modifiers $modifiers): View
    {
        $item = $this->cartItem($itemId);
        $groups = $modifiers->forDisplay($item->product_id);

        return view('food::shop.edit', compact('item', 'groups'));
    }

    /**
     * Replace a cart line's choices after validating them against the current menu.
     */
    public function update(Request $request, int $itemId, Modifiers $modifiers, CartItemRepository $items): RedirectResponse
    {
        $item = $this->cartItem($itemId);

        try {
            $snapshot = $modifiers->resolve($item->product_id, $request->input('food_choices', []));
            $modifiers->validateStock($item->quantity, $snapshot);
        } catch (FulfillmentUnavailable $exception) {
            throw ValidationException::withMessages(['food_choices' => $exception->getMessage()]);
        }

        $additional = $item->additional;
        $additional['food_choices'] = $modifiers->quantities($snapshot);

        $items->update(['additional' => $additional], $item->id);

        Cart::getCart()->unsetRelation('items')->unsetRelation('all_items');
        Shipping::removeAllShippingRates();
        Cart::collectTotals();

        return redirect()->route('shop.checkout.cart.index');
    }

    /**
     * Resolve the line inside the current cart and require an enabled food channel.
     */
    protected function cartItem(int $itemId): CartItem
    {
        $cart = Cart::getCart();
        $item = $cart?->items->firstWhere('id', $itemId);

        abort_unless(
            $item?->type === 'dish'
            && app(Fulfillment::class)->enabled($cart->channel->code),
            404,
        );

        return $item;
    }
}
