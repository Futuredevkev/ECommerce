<?php

use Webkul\Product\Helpers\SEO;
use Webkul\Product\Models\ProductInventoryIndex;

// ============================================================================
// Availability For Search Engines
// ============================================================================

it('should tell search engines whether the product can be bought', function () {
    $product = $this->createSimpleProduct();

    ProductInventoryIndex::query()->where('product_id', $product->id)->update(['qty' => 5]);

    expect(app(SEO::class)->getProductOffers($product->fresh())['availability'])->toBe('https://schema.org/InStock');

    ProductInventoryIndex::query()->where('product_id', $product->id)->update(['qty' => 0]);

    expect(app(SEO::class)->getProductOffers($product->fresh())['availability'])->toBe('https://schema.org/OutOfStock');
});
