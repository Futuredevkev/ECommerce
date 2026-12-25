<?php

use Illuminate\Support\Facades\Event;
use Webkul\Marketing\Models\URLRewrite;
use Webkul\Product\Contracts\Product;

use function Pest\Laravel\get;

/**
 * Give a product a new address the way its form does, with the event that keeps the old one working.
 */
function changeProductAddress(Product $product, string $address): Product
{
    request()->merge(['url_key' => $address, 'locale' => 'en']);

    Event::dispatch('catalog.product.update.before', $product->id);

    $product->attribute_values()->where('attribute_id', 3)->update(['text_value' => $address]);

    return $product->fresh();
}

/**
 * The address a visitor of an old address is sent to, if any.
 */
function redirectedAddress(string $address): ?string
{
    return URLRewrite::query()->where(['request_path' => $address, 'locale' => 'en'])->value('target_path');
}

// ============================================================================
// Address Changes
// ============================================================================

it('should send every former address of a product to its current one', function () {
    $product = $this->createSimpleProduct();

    $first = $product->url_key;

    $second = $first.'-second';

    $third = $first.'-third';

    $product = changeProductAddress($product, $second);

    $product = changeProductAddress($product, $third);

    expect(redirectedAddress($first))->toBe($third)
        ->and(redirectedAddress($second))->toBe($third)
        ->and(redirectedAddress($third))->toBeNull();

    $product = changeProductAddress($product, $first);

    expect(redirectedAddress($first))->toBeNull()
        ->and(redirectedAddress($second))->toBe($first)
        ->and(redirectedAddress($third))->toBe($first);
});

it('should open the product that takes over the former address of another', function () {
    $moved = $this->createSimpleProduct();

    $address = $moved->url_key;

    changeProductAddress($moved, $address.'-moved');

    changeProductAddress($this->createSimpleProduct(), $address);

    get('/'.$address)->assertOk();
});
