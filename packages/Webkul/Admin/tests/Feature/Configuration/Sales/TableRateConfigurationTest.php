<?php

use function Pest\Laravel\get;
use function Pest\Laravel\postJson;

/**
 * Save the given table of shipping rates in the default channel.
 */
function saveShippingTable(string $rates)
{
    return postJson(route('admin.configuration.store', ['sales', 'carriers']), [
        'locale' => app()->getLocale(),
        'channel' => core()->getDefaultChannelCode(),
        'sales' => ['carriers' => ['tablerate' => [
            'active' => '1',
            'title' => 'Courier',
            'description' => '',
            'rates' => $rates,
        ]]],
    ]);
}

// ============================================================================
// Shipping Rates Table
// ============================================================================

it('should offer the table of rates and the store pickup in the shipping settings', function () {
    $this->loginAsAdmin();

    get(route('admin.configuration.index', ['sales', 'carriers']))
        ->assertOk()
        ->assertSee('name="sales[carriers][tablerate][rates]"', false)
        ->assertSee('name="sales[carriers][pickup][active]"', false);
});

it('should save a table of rates written in the expected format', function (string $rates) {
    $this->loginAsAdmin();

    saveShippingTable($rates)->assertRedirect();

    expect(core()->getConfigData('sales.carriers.tablerate.rates'))->toBe($rates);
})->with([
    'no rows' => '',
    'one row' => '*;*;;0;5',
    'several rows' => "UY;11*, 11200;2.5;0;4.50\nBR;*;;100;0",
]);

it('should refuse a table of rates the store could not read', function (string $rates) {
    $this->loginAsAdmin();

    saveShippingTable($rates)->assertJsonValidationErrorFor('sales.carriers.tablerate.rates');
})->with([
    'missing price' => '*;*;;0;',
    'missing column' => '*;*;0;5',
    'negative price' => '*;*;;0;-5',
]);

it('should name every column of the rates table', function () {
    $this->loginAsAdmin();

    expect(get(route('admin.configuration.index', ['sales', 'carriers']))->assertOk()->content())
        ->toContain("heading: '".trans('admin::app.configuration.index.sales.shipping-methods.table-rate-shipping.max-weight')."'")
        ->not->toMatch("/heading: '(?:admin|food)::/");
});
