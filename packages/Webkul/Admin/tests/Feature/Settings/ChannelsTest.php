<?php

use Illuminate\Http\UploadedFile;
use Webkul\Attribute\CatalogProfiles;
use Webkul\Attribute\Repositories\AttributeFamilyRepository;
use Webkul\Core\Models\Channel;
use Webkul\Core\Models\Locale;
use Webkul\Food\Fulfillment;
use Webkul\Product\Models\Product;

use function Pest\Laravel\deleteJson;
use function Pest\Laravel\get;
use function Pest\Laravel\postJson;
use function Pest\Laravel\putJson;

// ============================================================================
// Index
// ============================================================================

it('should return the channel index page', function () {
    $this->loginAsAdmin();

    get(route('admin.settings.channels.index'))
        ->assertOk()
        ->assertSeeText(trans('admin::app.settings.channels.index.title'))
        ->assertSeeText(trans('admin::app.settings.channels.index.create-btn'));
});

it('should deny guest access to the channel index page', function () {
    get(route('admin.settings.channels.index'))
        ->assertRedirect(route('admin.session.create'));
});

// ============================================================================
// Create
// ============================================================================

it('should return the channel create page', function () {
    $this->loginAsAdmin();

    get(route('admin.settings.channels.create'))
        ->assertOk()
        ->assertSeeText(trans('admin::app.settings.channels.create.title'));
});

// ============================================================================
// Store
// ============================================================================

it('should store a newly created channel', function () {
    $this->loginAsAdmin();

    postJson(route('admin.settings.channels.store'), $data = [
        'code' => $code = fake()->numerify('code######'),
        'theme' => $code,
        'hostname' => 'http://'.fake()->ipv4(),
        'root_category_id' => 1,
        'default_locale_id' => 1,
        'base_currency_id' => 1,
        'name' => fake()->name(),
        'description' => fake()->sentence(),
        'inventory_sources' => [1],
        'locales' => [1],
        'currencies' => [1],
        'seo_title' => fake()->sentence(),
        'seo_description' => fake()->sentence(),
        'seo_keywords' => fake()->words(3, true),
        'is_maintenance_on' => false,
        'logo' => [UploadedFile::fake()->image('logo.png')],
        'favicon' => [UploadedFile::fake()->image('favicon.png')],
    ])
        ->assertRedirect(route('admin.settings.channels.index'));

    $this->assertDatabaseHas('channels', [
        'code' => $data['code'],
        'hostname' => $data['hostname'],
        'root_category_id' => 1,
        'default_locale_id' => 1,
        'base_currency_id' => 1,
    ]);
});

it('should name the logo and favicon by their labels when they are not images on store', function () {
    $this->loginAsAdmin();

    postJson(route('admin.settings.channels.store'), [
        'logo' => ['image_0' => UploadedFile::fake()->image('logo.php')],
        'favicon' => ['image_0' => UploadedFile::fake()->image('favicon.php')],
    ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors([
            'logo.image_0' => 'The Logo field',
            'favicon.image_0' => 'The Favicon field',
        ]);
});

it('should fail validation when required fields are missing on store', function () {
    $this->loginAsAdmin();

    postJson(route('admin.settings.channels.store'))
        ->assertUnprocessable()
        ->assertJsonValidationErrorFor('code')
        ->assertJsonValidationErrorFor('name')
        ->assertJsonValidationErrorFor('inventory_sources')
        ->assertJsonValidationErrorFor('root_category_id')
        ->assertJsonValidationErrorFor('locales')
        ->assertJsonValidationErrorFor('default_locale_id')
        ->assertJsonValidationErrorFor('currencies')
        ->assertJsonValidationErrorFor('base_currency_id')
        ->assertJsonValidationErrorFor('seo_title')
        ->assertJsonValidationErrorFor('seo_description')
        ->assertJsonValidationErrorFor('seo_keywords');
});

// ============================================================================
// Edit
// ============================================================================

it('should return the channel edit page', function () {
    $channel = Channel::factory()->create();

    $this->loginAsAdmin();

    get(route('admin.settings.channels.edit', $channel->id))
        ->assertOk()
        ->assertSeeText(trans('admin::app.settings.channels.edit.title'));
});

// ============================================================================
// Update
// ============================================================================

it('should update an existing channel', function () {
    $channel = Channel::factory()->create();

    $this->loginAsAdmin();

    putJson(route('admin.settings.channels.update', $channel->id), $data = [
        'code' => $channel->code,

        app()->getLocale() => [
            'name' => fake()->name(),
            'seo_title' => fake()->sentence(),
            'seo_description' => fake()->sentence(),
            'seo_keywords' => fake()->words(3, true),
            'description' => fake()->sentence(),
        ],

        'hostname' => 'http://'.fake()->ipv4(),
        'root_category_id' => 1,
        'default_locale_id' => 1,
        'base_currency_id' => 1,
        'inventory_sources' => [1],
        'locales' => [1],
        'currencies' => [1],
        'is_maintenance_on' => false,
    ])
        ->assertRedirect(route('admin.settings.channels.index'));

    $this->assertDatabaseHas('channels', [
        'id' => $channel->id,
        'code' => $data['code'],
        'hostname' => $data['hostname'],
    ]);
});

it('should name the logo and favicon by their labels when they are not images on update', function () {
    $channel = Channel::factory()->create();

    $this->loginAsAdmin();

    putJson(route('admin.settings.channels.update', $channel->id), [
        'logo' => ['image_0' => UploadedFile::fake()->image('logo.php')],
        'favicon' => ['image_0' => UploadedFile::fake()->image('favicon.php')],
    ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors([
            'logo.image_0' => 'The Logo field',
            'favicon.image_0' => 'The Favicon field',
        ]);
});

it('should fail validation when required fields are missing on update', function () {
    $channel = Channel::factory()->create();

    $this->loginAsAdmin();

    putJson(route('admin.settings.channels.update', $channel->id))
        ->assertUnprocessable()
        ->assertJsonValidationErrorFor('code')
        ->assertJsonValidationErrorFor('en.name')
        ->assertJsonValidationErrorFor('en.seo_title')
        ->assertJsonValidationErrorFor('en.seo_description')
        ->assertJsonValidationErrorFor('en.seo_keywords')
        ->assertJsonValidationErrorFor('inventory_sources')
        ->assertJsonValidationErrorFor('root_category_id')
        ->assertJsonValidationErrorFor('locales')
        ->assertJsonValidationErrorFor('default_locale_id')
        ->assertJsonValidationErrorFor('currencies')
        ->assertJsonValidationErrorFor('base_currency_id');
});

it('should refuse a channel name longer than its column holds on update', function () {
    $channel = Channel::factory()->create();
    $locale = app()->getLocale();

    $this->loginAsAdmin();

    putJson(route('admin.settings.channels.update', $channel->id), [
        'code' => $channel->code,

        $locale => [
            'name' => str_repeat('a', 256),
            'seo_title' => fake()->sentence(),
            'seo_description' => fake()->sentence(),
            'seo_keywords' => fake()->words(3, true),
        ],

        'root_category_id' => 1,
        'default_locale_id' => 1,
        'base_currency_id' => 1,
        'inventory_sources' => [1],
        'locales' => [1],
        'currencies' => [1],
    ])
        ->assertUnprocessable()
        ->assertOnlyJsonValidationErrors(["{$locale}.name"]);
});

it('should save SEO for a non-default locale via the locale switcher', function () {
    $channel = Channel::factory()->create();

    $targetLocale = Locale::factory()->create();

    $this->loginAsAdmin();

    $futureSeoTitle = fake()->sentence();

    putJson(
        route('admin.settings.channels.update', ['id' => $channel->id, 'locale' => $targetLocale->code]),
        [
            'code' => $channel->code,

            $targetLocale->code => [
                'name' => fake()->name(),
                'seo_title' => $futureSeoTitle,
                'seo_description' => fake()->sentence(),
                'seo_keywords' => fake()->words(3, true),
            ],

            'hostname' => 'http://'.fake()->ipv4(),
            'root_category_id' => 1,
            'default_locale_id' => 1,
            'base_currency_id' => 1,
            'inventory_sources' => [1],
            'locales' => [1],
            'currencies' => [1],
        ]
    )
        ->assertRedirect(route('admin.settings.channels.index'));

    $translation = $channel->fresh()->translate($targetLocale->code);

    expect($translation)->not->toBeNull();
    expect($translation->home_seo['meta_title'] ?? null)->toBe($futureSeoTitle);
});

// ============================================================================
// Delete
// ============================================================================

it('should delete a channel', function () {
    $channel = Channel::factory()->create();

    $this->loginAsAdmin();

    deleteJson(route('admin.settings.channels.delete', $channel->id))
        ->assertOk()
        ->assertSeeText(trans('admin::app.settings.channels.index.delete-success'));

    $this->assertDatabaseMissing('channels', ['id' => $channel->id]);
});

it('should not delete the default channel', function () {
    $channel = core()->getDefaultChannel();

    $this->loginAsAdmin();

    deleteJson(route('admin.settings.channels.delete', $channel->id))
        ->assertBadRequest()
        ->assertJsonPath('message', trans('admin::app.settings.channels.index.last-delete-error'));

    $this->assertDatabaseHas('channels', ['id' => $channel->id]);
});

it('should return 404 when deleting a channel that does not exist', function () {
    $this->loginAsAdmin();

    deleteJson(route('admin.settings.channels.delete', 999999))
        ->assertNotFound();
});

// ============================================================================
// Catalog Profiles
// ============================================================================

it('provisions the selected industries without mixing their forms or replacing existing families', function () {
    $this->loginAsAdmin();
    $industries = ['electronics', 'fashion', 'food'];
    $data = [
        'code' => 'mixed_shop',
        'catalog_industries' => $industries,
        'theme' => 'auto',
        'hostname' => 'mixed.example.org',
        'root_category_id' => 1,
        'default_locale_id' => 1,
        'base_currency_id' => 1,
        'name' => 'Mixed',
        'inventory_sources' => [1],
        'locales' => [1],
        'currencies' => [1],
        'seo_title' => 'Shop',
        'seo_description' => 'Our catalog',
        'seo_keywords' => 'Catalog',
    ];
    postJson(route('admin.settings.channels.store'), $data)->assertRedirect();
    $channel = Channel::where('code', $data['code'])->firstOrFail();
    $families = app(AttributeFamilyRepository::class);
    $electronics = $families->findOneByField('code', 'catalog_electronics');
    $clothing = $families->findOneByField('code', 'catalog_fashion');
    $food = app(Fulfillment::class);

    expect($channel->theme)->toBe('barrio')
        ->and($channel->catalog_industries)->toBe($industries)
        ->and($electronics->custom_attributes()->pluck('attributes.code')->all())->toContain('power_w', 'voltage', 'warranty_months', 'weight')->not->toContain('size')
        ->and($clothing->custom_attributes()->pluck('attributes.code')->all())->toContain('size', 'color')->not->toContain('voltage')
        ->and(CatalogProfiles::filters($channel, null)->pluck('code')->all())->toContain('price', 'brand', 'size')
        ->and($food->serves($channel->code, [['type' => 'simple']]))->toBeFalse()
        ->and($food->serves($channel->code, [['type' => 'dish']]))->toBeTrue();

    $created = postJson(route('admin.catalog.products.store'), [
        'sku' => 'qa-appliance',
        'type' => 'simple',
        'attribute_family_id' => $electronics->id,
        'channel_id' => $channel->id,
    ])->assertOk();

    $product = Product::where('sku', 'qa-appliance')->firstOrFail();
    $product->categories()->sync([1]);

    $editUrl = route('admin.catalog.products.edit', [$product->id, 'channel' => $channel->code]);
    $created->assertJsonPath('data.redirect_url', $editUrl);
    get($editUrl)
        ->assertOk()
        ->assertSeeText(trans('admin::storefront.power-w'))
        ->assertSeeText(trans('admin::storefront.voltage'))
        ->assertSee('for="power_w"', false)
        ->assertDontSee('for="size"', false);

    expect($product->channels()->pluck('channels.id')->all())->toBe([$channel->id])
        ->and(CatalogProfiles::filters($channel, 1)->pluck('code')->all())->toContain('brand')->not->toContain('size');

    $update = $data;
    unset($update['catalog_industries'], $update['theme']);
    $update['configure_catalog'] = 1;
    $update[core()->getRequestedLocaleCode()] = array_intersect_key($data, array_flip(['name', 'seo_title', 'seo_description', 'seo_keywords']));
    putJson(route('admin.settings.channels.update', $channel->id), $update)->assertRedirect();

    expect($channel->fresh()->catalog_industries)->toBe([])
        ->and($channel->fresh()->theme)->toBe('barrio')
        ->and($food->enabled($channel->code))->toBeFalse();

    $electronics->update(['name' => 'My own equipment']);
    $data['code'] = 'second_store';
    $data['hostname'] = 'second.example.org';
    $data['catalog_industries'] = ['electronics'];
    postJson(route('admin.settings.channels.store'), $data)->assertRedirect();
    $second = Channel::where('code', $data['code'])->firstOrFail();

    expect($second->theme)->toBe('nexo')
        ->and(CatalogProfiles::filters($second, null)->pluck('code')->all())->not->toContain('size')
        ->and($electronics->fresh()->name)->toBe('My own equipment')
        ->and($food->enabled($second->code))->toBeFalse();
});

it('rejects unknown and repeated industry keys', function () {
    $this->loginAsAdmin();
    postJson(route('admin.settings.channels.store'), ['catalog_industries' => ['unknown', 'food', 'food']])
        ->assertUnprocessable()->assertJsonValidationErrors(['catalog_industries.0', 'catalog_industries.2']);
});
