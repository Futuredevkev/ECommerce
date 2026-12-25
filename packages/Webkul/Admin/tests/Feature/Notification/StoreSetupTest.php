<?php

use Webkul\Admin\SystemHealth\SystemHealth;

use function Pest\Laravel\get;

/**
 * The state of a check in the report, and the problem it describes.
 */
function setupState(string $check): array
{
    return collect(app(SystemHealth::class)->report())->firstWhere('name', $check);
}

/**
 * Switch every method of a kind off in the default channel.
 */
function switchOffMethods(string $section, array $codes): void
{
    test()->setConfig(collect($codes)->mapWithKeys(fn ($code) => ["sales.{$section}.{$code}.active" => '0'])->all());
}

// ============================================================================
// What A Store Needs Before Opening
// ============================================================================

it('should ask for a payment method and name the channel without one', function () {
    switchOffMethods('payment_methods', array_keys(config('payment_methods')));

    $payments = setupState('payments');

    expect($payments['state'])->toBe('failing')
        ->and($payments['message'])->toContain(core()->getDefaultChannel()->name)
        ->and($payments['url'])->toContain('payment_methods');
});

it('should ask for a shipping method only once the store sells something that ships', function () {
    switchOffMethods('carriers', array_keys(config('carriers')));

    $this->createSimpleProduct();

    expect(setupState('shipping')['state'])->toBe('failing');
});

it('should ask for the address of the store until it is complete', function () {
    $this->setConfig(['sales.shipping.origin.address' => 'Main 1', 'sales.shipping.origin.city' => 'Montevideo', 'sales.shipping.origin.country' => '']);

    expect(setupState('store-address')['state'])->toBe('failing');
});

it('should count a complete store as ready', function () {
    $this->setConfig(['sales.payment_methods.cashondelivery.active' => '1', 'sales.carriers.flatrate.active' => '1', 'sales.shipping.origin.address' => 'Main 1', 'sales.shipping.origin.city' => 'Montevideo', 'sales.shipping.origin.country' => 'UY']);

    expect(setupState('payments')['state'])->toBe('healthy')
        ->and(setupState('store-address')['state'])->toBe('healthy')
        ->and(setupState('meal-service')['state'])->toBe('idle');
});

it('should ask a food store for a way to hand meals over', function (array $settings, string $state) {
    $this->setConfig(['sales.carriers.meal.active' => '1', 'sales.payment_methods.cashondelivery.active' => '1', ...$settings]);

    expect(setupState('meal-service')['state'])->toBe($state);
})->with([
    'pickup' => [['sales.carriers.meal.pickup' => '1', 'sales.carriers.meal.delivery' => '0'], 'healthy'],
    'delivery without an area' => [['sales.carriers.meal.pickup' => '0', 'sales.carriers.meal.delivery' => '1'], 'failing'],
    'delivery with an area' => [['sales.carriers.meal.pickup' => '0', 'sales.carriers.meal.delivery' => '1', 'sales.carriers.meal.country' => 'UY', 'sales.carriers.meal.postcodes' => '11*'], 'healthy'],
]);

it('should list what is left to set up on the health page', function () {
    $this->loginAsAdmin();

    get(route('admin.configuration.index', ['slug' => 'about', 'slug2' => 'system_health']))
        ->assertOk()
        ->assertSeeText(trans('admin::app.configuration.index.about.system-health.checks.payments.title'))
        ->assertSeeText(trans('admin::app.configuration.index.about.system-health.checks.store-address.title'));
});
