<?php

use Illuminate\Support\Facades\Event;
use Webkul\CatalogRule\Models\CatalogRule;
use Webkul\CatalogRule\Repositories\CatalogRuleRepository;
use Webkul\Product\Helpers\Indexers\Price as PriceIndexer;

/**
 * Save changes to a rule the way the panel does, with its events.
 */
function saveOverlappingRule(CatalogRule $rule, array $changes): void
{
    Event::dispatch('promotions.catalog_rule.update.before', $rule->id);

    $rule = CatalogRule::query()->find($rule->id);

    $rule->update($changes);

    Event::dispatch('promotions.catalog_rule.update.after', $rule);
}

// ============================================================================
// Overlapping Rules
// ============================================================================

it('should keep the active promotions when a disabled one is saved', function () {
    $product = $this->createSimpleProduct(['price' => ['float_value' => 1000]]);

    $this->createCatalogRuleForPricing(['action_type' => 'by_percent', 'discount_amount' => 20]);

    $this->createCatalogRuleForPricing(['action_type' => 'by_percent', 'discount_amount' => 50, 'status' => 0]);

    $this->assertCartItemPrice($this->addProductToCart($product->id)->assertOk(), 800);
});

it('should leave the other promotions in force when one is disabled', function () {
    $product = $this->createSimpleProduct(['price' => ['float_value' => 1000]]);

    $this->createCatalogRuleForPricing(['action_type' => 'by_percent', 'discount_amount' => 20, 'sort_order' => 1]);

    $disabled = $this->createCatalogRuleForPricing(['action_type' => 'by_fixed', 'discount_amount' => 100, 'sort_order' => 2]);

    expect($this->listedPrice($product))->toBePrice(700);

    saveOverlappingRule($disabled, ['status' => 0]);

    expect($this->listedPrice($product))->toBePrice(800);

    $this->assertCartItemPrice($this->addProductToCart($product->id)->assertOk(), 800);
});

it('should leave the other promotions in force when one is deleted', function (int $position) {
    $product = $this->createSimpleProduct(['price' => ['float_value' => 1000]]);

    $rules = [
        $this->createCatalogRuleForPricing(['action_type' => 'by_percent', 'discount_amount' => 20, 'sort_order' => 1]),
        $this->createCatalogRuleForPricing(['action_type' => 'by_percent', 'discount_amount' => 50, 'sort_order' => 2]),
    ];

    expect($this->listedPrice($product))->toBePrice(400);

    Event::dispatch('promotions.catalog_rule.delete.before', $rules[$position]->id);

    app(CatalogRuleRepository::class)->delete($rules[$position]->id);

    expect($this->listedPrice($product))->toBePrice([500, 800][$position]);

    $this->assertCartItemPrice($this->addProductToCart($product->id)->assertOk(), [500, 800][$position]);
})->with([0, 1]);

it('should bring back a promotion another one was holding back once that one is disabled', function () {
    $product = $this->createSimpleProduct(['price' => ['float_value' => 1000]]);

    $first = $this->createCatalogRuleForPricing(['action_type' => 'by_percent', 'discount_amount' => 50, 'sort_order' => 1, 'end_other_rules' => 1]);

    $this->createCatalogRuleForPricing(['action_type' => 'by_percent', 'discount_amount' => 20, 'sort_order' => 2]);

    expect($this->listedPrice($product))->toBePrice(500);

    saveOverlappingRule($first, ['status' => 0]);

    expect($this->listedPrice($product))->toBePrice(800);
});

it('should keep the promotions of every product when a configurable product without variants is saved', function () {
    $product = $this->createSimpleProduct(['price' => ['float_value' => 1000]]);

    $this->createCatalogRuleForPricing(['action_type' => 'by_percent', 'discount_amount' => 20]);

    $this->createConfigurableProduct([]);

    app(PriceIndexer::class)->reindexProducts([$product->id]);

    expect($this->listedPrice($product))->toBePrice(800);
});
