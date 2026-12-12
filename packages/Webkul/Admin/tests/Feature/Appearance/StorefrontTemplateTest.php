<?php

use Illuminate\Http\UploadedFile;
use Webkul\Attribute\Repositories\AttributeRepository;
use Webkul\Category\Models\Category;
use Webkul\Category\Repositories\CategoryRepository;
use Webkul\Core\Models\Channel;
use Webkul\Core\Models\Locale;
use Webkul\Shop\Http\Middleware\PreviewChannel;
use Webkul\Theme\Enums\SectionTypeEnum;
use Webkul\Theme\Repositories\SectionRepository;
use Webkul\Theme\SectionAppearance;
use Webkul\Theme\Sections\Brand;
use Webkul\Theme\Sections\ImageCarousel;
use Webkul\Theme\StorefrontTemplates;
use Webkul\User\Models\Admin;
use Webkul\User\Models\Role;

use function Pest\Laravel\get;
use function Pest\Laravel\getJson;
use function Pest\Laravel\post;
use function Pest\Laravel\postJson;

// ============================================================================
// Template Publication
// ============================================================================

it('uses the preview channel for search and category facets only with permission', function () {
    $host = core()->getCurrentChannel();
    $root = Category::factory()->create(['parent_id' => null]);
    $child = Category::factory()->create(['parent_id' => $root->id]);
    $override = Category::factory()->create(['parent_id' => $root->id]);
    $locale = Locale::factory()->create();
    $channel = Channel::factory()->create([
        'root_category_id' => $root->id,
        'default_locale_id' => $locale->id,
        'base_currency_id' => $host->base_currency_id,
        'theme' => $host->theme,
    ]);
    $channel->locales()->sync([$locale->id]);
    $channel->currencies()->sync([$host->base_currency_id]);

    $attributes = app(AttributeRepository::class);
    $categories = app(CategoryRepository::class);
    $price = $attributes->findOneByField('code', 'price');
    $color = $attributes->findOneByField('code', 'color');
    $categories->setFilterableAttributes($host->root_category_id, [$color->id]);
    $categories->setFilterableAttributes($root->id, [$price->id]);
    $categories->setFilterableAttributes($override->id, [$color->id]);

    $option = $color->options()->create(['admin_name' => 'Preview option', 'sort_order' => 1]);
    $option->translateOrNew($locale->code)->label = 'Localized preview option';
    $option->save();
    $preview = [
        PreviewChannel::PARAMETER => $channel->code,
        PreviewChannel::LOCALE_PARAMETER => $locale->code,
    ];

    getJson(route('shop.api.categories.attributes', $preview))
        ->assertOk()
        ->assertJsonPath('data.0.code', 'color');

    $this->loginAsAdminWithPermissions(['dashboard']);
    getJson(route('shop.api.categories.attributes', $preview + ['category_id' => $child->id]))
        ->assertNotFound();
    get(route('shop.search.index', $preview + ['design_preview' => '1']))
        ->assertForbidden();

    $this->loginAsAdminWithPermissions(['appearance.sections']);
    get(route('shop.search.index', $preview + ['design_preview' => '1']))
        ->assertOk()
        ->assertSee($channel->code)
        ->assertSee(PreviewChannel::LOCALE_PARAMETER);

    foreach ([null, $child->id, $override->id] as $id) {
        core()->setCurrentChannel($host);
        getJson(route('shop.api.categories.attributes', $preview + ['category_id' => $id]))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.code', $id === $override->id ? 'color' : 'price');
    }

    core()->setCurrentChannel($host);
    getJson(route('shop.api.categories.attribute_options', $preview + [
        'attribute_id' => $color->id,
        'search' => 'Localized preview option',
    ]))->assertOk()->assertJsonFragment(['name' => 'Localized preview option']);
});

it('stages an empty home page without changing the live design until publication', function () {
    $this->loginAsAdmin();

    $id = postJson(route('admin.appearance.sections.store', 'default'), [
        'type' => 'hero',
        'name' => 'Existing welcome',
    ])->assertOk()->json('section.id');

    postJson(route('admin.appearance.sections.draft', $id), [
        'options' => ['title' => 'Existing welcome'],
    ])->assertOk();
    postJson(route('admin.appearance.sections.publish', 'default'))->assertOk();

    $apply = route('admin.appearance.sections.apply_template', 'default');
    postJson($apply, ['template' => 'blank'])->assertUnprocessable();
    post($apply, ['template' => 'blank', 'confirmed' => '1'])->assertRedirect();

    auth()->shouldUse('customer');
    get(route('shop.home.index'))->assertSee('Existing welcome');
    get(route('shop.appearance.preview', ['theme' => 'default']))->assertOk()->assertDontSee('Existing welcome');

    postJson(route('admin.appearance.sections.publish', 'default'))->assertOk();
    auth()->shouldUse('customer');
    get(route('shop.home.index'))->assertDontSee('Existing welcome');

    post(route('admin.appearance.sections.restore', 'default'), ['confirmed' => '1'])->assertRedirect();
    auth()->shouldUse('customer');
    get(route('shop.home.index'))->assertSee('Existing welcome');
});

it('previews a full-width photo without changing the published composition', function () {
    $this->loginAsAdmin();

    $id = postJson(route('admin.appearance.sections.store', 'default'), [
        'type' => 'hero',
        'name' => 'Editorial photo',
    ])->assertOk()->json('section.id');

    $photo = app(SectionRepository::class)->storeImage($id, UploadedFile::fake()->image('editorial.jpg', 800, 500));

    postJson(route('admin.appearance.sections.draft', $id), [
        'options' => ['title' => 'Editorial photo', 'image' => $photo, 'layout' => 'split'],
    ])->assertOk();

    postJson(route('admin.appearance.sections.publish', 'default'))->assertOk();

    postJson(route('admin.appearance.sections.draft', $id), [
        'options' => ['title' => 'Editorial photo', 'image' => $photo, 'layout' => 'full-width-image', 'focus_x' => 120, 'focus' => 20],
    ])->assertOk();

    get(route('admin.appearance.sections.fields', $id))
        ->assertJsonPath('options.layout', 'full-width-image')
        ->assertJsonPath('options.focus_x', 100);

    get(route('shop.appearance.preview', ['theme' => 'default']))
        ->assertOk()
        ->assertSee('h-[clamp(15rem,46vw,37rem)]', false)
        ->assertSee('object-position: 100% 20%', false);

    get(route('shop.home.index'))->assertOk()->assertDontSee('h-[clamp(15rem,46vw,37rem)]', false);
});

it('accepts exact hex colors and individual section typography on the published storefront', function () {
    $this->loginAsAdmin();

    $id = postJson(route('admin.appearance.sections.store', 'default'), [
        'type' => 'hero',
        'name' => 'Styled promotion',
    ])->assertOk()->json('section.id');

    get(route('admin.appearance.sections.fields', $id))
        ->assertOk()
        ->assertJsonPath('options.title_appearance.weight', 'default');

    postJson(route('admin.appearance.sections.draft', $id), [
        'options' => [
            'title' => 'Styled promotion',
            'description' => 'Promotion details',
            'placement' => 'catalog',
            'section_background' => '#123a9F',
            'section_foreground' => '#f9fcff',
            'section_font' => 'georgia',
            'section_weight' => 'bold',
            'section_spacing' => 'compact',
            'title_appearance' => ['font' => 'monospace', 'foreground' => '#fff0d2', 'font_size' => 48, 'font_size_mobile' => '28'],
            'description_appearance' => ['weight' => 'regular', 'foreground' => 'invalid'],
            'link_label' => 'View offer',
            'link_appearance' => ['background' => '#e1d4ff'],
        ],
    ])->assertOk();

    get(route('shop.search.index'))->assertDontSee('Styled promotion');
    get(route('shop.search.index', ['design_preview' => 1]))
        ->assertOk()
        ->assertSee('Styled promotion')
        ->assertSee('--section-background: #123a9f', false)
        ->assertSee('--section-foreground: #f9fcff', false)
        ->assertSee('color: #fff0d2; font-family: ui-monospace, monospace', false)
        ->assertSee('--storefront-font-size-desktop: 3rem', false)
        ->assertSee('--storefront-font-size-mobile: 1.75rem', false)
        ->assertSee('font-weight: 400', false)
        ->assertSee('background-color: #e1d4ff; color: #000000', false)
        ->assertDontSee('color: invalid', false)
        ->assertSee('data-section-weight="bold"', false);

    postJson(route('admin.appearance.sections.publish', 'default'))->assertOk();
    get(route('shop.search.index'))->assertOk()->assertSee('--section-font: Georgia, serif', false);
});

it('previews and publishes individual native element styles and restores their defaults', function () {
    $this->loginAsAdmin();

    $id = postJson(route('admin.appearance.sections.store', 'default'), [
        'type' => 'native_layout',
        'name' => 'Native element appearance',
    ])->assertOk()->json('section.id');

    get(route('admin.appearance.sections.fields', $id))
        ->assertOk()
        ->assertJsonPath('options.catalog_appearance.title.font_size', null)
        ->assertJsonPath('options.cards_appearance.action.radius', null);

    postJson(route('admin.appearance.sections.publish', 'default'))->assertOk();

    postJson(route('admin.appearance.sections.draft', $id), [
        'options' => [
            'catalog_appearance' => [
                'title' => ['foreground' => '#168440', 'font_size' => 44, 'font_size_mobile' => '80', 'radius' => 0],
                'unknown' => ['background' => '#000001'],
            ],
            'cards_appearance' => [
                'action' => ['background' => '#f5da45', 'font_size_mobile' => '16'],
            ],
            'account_appearance' => [
                'submit' => ['background' => '#182273', 'radius' => 12],
            ],
        ],
    ])->assertOk();

    get(route('admin.appearance.sections.fields', $id))
        ->assertOk()
        ->assertJsonPath('options.catalog_appearance.title.font_size', 44)
        ->assertJsonPath('options.catalog_appearance.title.font_size_mobile', null)
        ->assertJsonMissingPath('options.catalog_appearance.unknown');

    $search = route('shop.search.index');
    $preview = route('shop.search.index', ['design_preview' => 1]);

    get($search)->assertDontSee('color: #168440', false);

    get($preview)->assertOk()
        ->assertSee('color: #168440; --storefront-font-size-desktop: 2.75rem; border-radius: 0px', false)
        ->assertSee('background-color: #f5da45; color: #000000; --storefront-font-size-mobile: 1rem', false)
        ->assertDontSee('#000001', false);

    postJson(route('admin.appearance.sections.publish', 'default'))->assertOk();

    get($search)->assertSee('color: #168440', false);

    get(route('shop.customer.session.index'))
        ->assertOk()
        ->assertSee('background-color: #182273; color: #ffffff; border-radius: 12px', false);

    post(route('admin.appearance.sections.restore', 'default'), ['confirmed' => '1'])->assertRedirect();

    get($search)->assertDontSee('color: #168440', false);
});

it('keeps catalog carousel content and layout through preview and publication', function (string $type) {
    $this->loginAsAdmin();

    $id = postJson(route('admin.appearance.sections.store', 'default'), [
        'type' => $type,
        'name' => 'Curated list',
    ])->assertOk()->json('section.id');

    postJson(route('admin.appearance.sections.draft', $id), [
        'options' => [
            'title' => 'Curated list',
            'filters' => ['limit' => '6'],
            'layout' => 'grid',
            'desktop' => 3,
            'mobile' => 1,
            'scroll_motion' => 'motion-none',
            'title_appearance' => ['font_size' => 42],
        ],
    ])->assertOk();

    get(route('admin.appearance.sections.fields', $id))
        ->assertOk()
        ->assertJsonPath('options.filters.limit', '6')
        ->assertJsonPath('options.layout', 'grid')
        ->assertJsonPath('options.desktop', 3)
        ->assertJsonPath('options.mobile', 1)
        ->assertJsonPath('options.scroll_motion', 'motion-none');

    get(route('shop.appearance.preview', ['theme' => 'default']))
        ->assertOk()
        ->assertSee('title="Curated list"', false)
        ->assertSee('limit=6', false);

    postJson(route('admin.appearance.sections.publish', 'default'))->assertOk();

    get(route('shop.home.index'))
        ->assertOk()
        ->assertSee('title="Curated list"', false)
        ->assertSee('"layout":"grid"', false)
        ->assertSee('"desktop":3', false)
        ->assertSee('"mobile":1', false)
        ->assertSee('--storefront-font-size-desktop: 2.625rem', false);
})->with(['product_carousel', 'category_carousel']);

it('bounds carousel motion and indicators and permits light brand accents', function () {
    $carousel = app(ImageCarousel::class);
    $brand = app(Brand::class);

    $slides = [['image' => 'themes/default/sections/1/photo.webp', 'alt' => 'Pizza at the oven', 'link' => '/menu']];

    expect($carousel->sanitize([
        'images' => $slides,
        'layout' => 'grid',
        'transition' => 'fade',
        'transition_ms' => 4000,
        'autoplay_seconds' => -5,
        'dot_size' => 0,
        'dot_active' => '#EDB1AA',
    ]))
        ->toMatchArray([
            'images' => $slides,
            'layout' => 'grid',
            'transition' => 'fade',
            'transition_ms' => 2000,
            'autoplay_seconds' => 0,
            'dot_size' => 0,
            'dot_active' => '#edb1aa',
        ])
        ->and($carousel->sanitize(['transition' => 'url()', 'dot_active' => '#red;display:none']))
        ->toMatchArray(['transition' => 'slide', 'dot_active' => ''])
        ->and($brand->sanitize(['primary' => '#F5DD62', 'background' => '#221144', 'heading_font' => 'poppins']))
        ->toMatchArray(['primary' => '#f5dd62', 'background' => '#221144', 'heading_font' => 'poppins']);
});

it('previews applies publishes and restores a template for the active channel', function (string $template) {
    $channel = core()->getDefaultChannel();
    $repository = app(SectionRepository::class);
    $existing = $repository->create([
        'type' => 'static_content',
        'status' => true,
        'channel_id' => $channel->id,
        'theme_code' => 'default',
        'sort_order' => 900,
        'name' => 'Legacy homepage',
    ]);
    $existing->translateOrNew(app()->getLocale())->options = ['html' => '<p>Legacy published homepage</p>'];
    $existing->save();

    $this->loginAsAdmin();

    get(route('shop.appearance.preview', ['theme' => 'default', 'template' => $template]))
        ->assertOk()
        ->assertSee($channel->name)
        ->assertDontSee('Legacy published homepage');

    get(route('shop.home.index'))->assertSee('Legacy published homepage');

    $catalog = route('shop.search.index');
    $catalogPreview = route('shop.search.index', ['design_preview' => 1]);
    $carousel = '<v-categories-carousel';
    $preview = get(route('shop.search.index', ['design_preview' => 1, 'template' => $template]))
        ->assertOk()
        ->assertSee($carousel, false);
    expect($preview->headers->get('Cache-Control'))->toContain('no-store');

    post(route('admin.appearance.sections.apply_template', 'default'), ['template' => $template])
        ->assertRedirect();

    expect($repository->getRenderable($channel->id, 'default')->firstWhere('id', $existing->id))->not->toBeNull();

    get(route('shop.appearance.preview', ['theme' => 'default']))
        ->assertOk()
        ->assertSee($channel->name)
        ->assertDontSee('Legacy published homepage');

    get($catalogPreview)->assertSee($carousel, false);
    get($catalog)->assertDontSee($carousel, false);

    postJson(route('admin.appearance.sections.publish', 'default'))->assertOk();

    $brand = $repository->getRenderable($channel->id, 'default')->firstWhere('type', 'brand');

    expect($brand)->not->toBeNull()
        ->and($brand->options)->toHaveKey('palette');

    expect($repository->pageBlocks($channel->id, 'default', app()->getLocale(), 'search')->get('catalog')->sole()->type)
        ->toBe(SectionTypeEnum::CATEGORY_CAROUSEL->value);

    get($catalog)->assertSee($carousel, false);

    get(route('shop.home.index'))
        ->assertSee('data-brand-font', false)
        ->assertSee('--font-dmserif: '.SectionAppearance::FONTS[StorefrontTemplates::DESIGNS[$template][5]], false)
        ->assertDontSee('Legacy published homepage');

    post(route('admin.appearance.sections.restore', 'default'), ['confirmed' => '1'])
        ->assertRedirect();

    get(route('shop.home.index'))
        ->assertSee('Legacy published homepage')
        ->assertDontSee('data-brand-font', false);

    get($catalog)->assertDontSee($carousel, false);
})->with(array_keys(StorefrontTemplates::DESIGNS));

it('requires editor permissions to preview apply publish and restore a template', function () {
    $preview = route('shop.appearance.preview', ['theme' => 'default', 'template' => 'mesa']);

    get($preview)->assertForbidden();

    $role = Role::factory()->create(['permission_type' => 'custom', 'permissions' => ['appearance.themes']]);
    $admin = Admin::factory()->create(['role_id' => $role->id]);

    $this->loginAsAdmin($admin);

    get($preview)->assertForbidden();
    postJson(route('admin.appearance.sections.apply_template', 'default'), ['template' => 'mesa'])->assertUnauthorized();
    postJson(route('admin.appearance.sections.publish', 'default'))->assertUnauthorized();
    postJson(route('admin.appearance.sections.restore', 'default'), ['confirmed' => '1'])->assertUnauthorized();
});

it('reorders the native catalog and custom content through draft publication and restores the original order', function () {
    $this->loginAsAdmin();

    $hero = postJson(route('admin.appearance.sections.store', 'default'), [
        'name' => 'Catalog promotion',
        'type' => 'hero',
    ])->assertOk()->json('section.id');

    postJson(route('admin.appearance.sections.draft', $hero), [
        'options' => ['title' => 'Visual catalog promotion', 'placement' => 'catalog'],
    ])->assertOk();

    $layout = postJson(route('admin.appearance.sections.store', 'default'), [
        'name' => 'Native page blocks',
        'type' => 'native_layout',
    ])->assertOk()->json('section.id');

    postJson(route('admin.appearance.sections.publish', 'default'))->assertOk();

    $search = route('shop.search.index');
    $preview = route('shop.search.index', ['design_preview' => 1]);
    $default = ['Visual catalog promotion', '<v-search>'];
    $moved = array_reverse($default);

    get($search)->assertSeeInOrder($default, false);

    postJson(route('admin.appearance.sections.draft', $layout), [
        'options' => ['catalog' => ['intro', 'page', 'footer-links', 'page', ['sections'], 'sections']],
    ])->assertOk();

    get($preview)->assertSeeInOrder($moved, false);
    get($search)->assertSeeInOrder($default, false);

    postJson(route('admin.appearance.sections.publish', 'default'))->assertOk();

    get($search)->assertSeeInOrder($moved, false);

    post(route('admin.appearance.sections.restore', 'default'), ['confirmed' => '1'])->assertRedirect();

    get($search)->assertSeeInOrder($default, false);
});

it('previews only the matching page block and publishes it independently of the home page', function () {
    $this->loginAsAdmin();

    $id = postJson(route('admin.appearance.sections.store', 'default'), [
        'name' => 'Catalog banner',
        'type' => 'hero',
    ])->assertOk()->json('section.id');

    postJson(route('admin.appearance.sections.draft', $id), [
        'options' => [
            'title' => 'Independent catalog banner',
            'placement' => 'catalog',
            'page_path' => '/search',
            'link_label' => 'View catalog',
            'link' => 'javascript:alert(1)',
        ],
    ])->assertOk();

    get(route('shop.search.index'))->assertDontSee('Independent catalog banner');

    get(route('shop.search.index', ['design_preview' => 1]))
        ->assertOk()
        ->assertSee('Independent catalog banner')
        ->assertDontSee('javascript:alert(1)', false);

    postJson(route('admin.appearance.sections.publish', 'default'))->assertOk();

    get(route('shop.search.index'))->assertSee('Independent catalog banner');
    get(route('shop.home.index'))->assertDontSee('Independent catalog banner');
});
