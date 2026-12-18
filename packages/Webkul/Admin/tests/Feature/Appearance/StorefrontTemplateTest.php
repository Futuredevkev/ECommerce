<?php

use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Webkul\Attribute\Repositories\AttributeRepository;
use Webkul\BookingProduct\Repositories\BookingProductRepository;
use Webkul\Category\Models\Category;
use Webkul\Category\Repositories\CategoryRepository;
use Webkul\Core\Exceptions\Handler;
use Webkul\Core\Models\Channel;
use Webkul\Core\Models\Locale;
use Webkul\Customer\Models\Customer;
use Webkul\Shop\Http\Middleware\PreviewChannel;
use Webkul\Shop\Mail\Customer\RegistrationNotification;
use Webkul\Theme\Enums\SectionTypeEnum;
use Webkul\Theme\Repositories\SectionRepository;
use Webkul\Theme\SectionAppearance;
use Webkul\Theme\SectionPlacement;
use Webkul\Theme\Sections\Brand;
use Webkul\Theme\Sections\Hero;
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

it('renders formatted content only on its selected page after publication', function (string $area, string $path, string $route) {
    $this->loginAsAdmin();

    $id = postJson(route('admin.appearance.sections.store', 'default'), [
        'type' => 'static_content',
        'name' => 'Formatted category intro',
    ])->assertOk()->json('section.id');

    postJson(route('admin.appearance.sections.draft', $id), [
        'options' => [
            'placement' => $area,
            'page_path' => $path,
            'html' => '<p><strong>Featured collections</strong></p><ul><li>Seasonal items</li></ul><iframe src="https://example.org"></iframe>',
        ],
    ])->assertOk();

    get(route($route, ['design_preview' => '1']))
        ->assertOk()
        ->assertSee('<strong>Featured collections</strong>', false)
        ->assertSee('<li>Seasonal items</li>', false)
        ->assertDontSee('https://example.org');

    get(route($route))->assertDontSee('Featured collections');

    postJson(route('admin.appearance.sections.publish', 'default'))->assertOk();

    auth()->shouldUse('customer');
    get(route($route))->assertSee('<strong>Featured collections</strong>', false);
    get(route('shop.home.index'))->assertDontSee('Featured collections');
})->with([
    'search' => ['catalog', '/search', 'shop.search.index'],
    'account sign-in' => ['account', '/customer/login', 'shop.customer.session.index'],
]);

it('validates custom brand font uploads and renders their family in the draft preview', function () {
    $this->loginAsAdmin();

    $id = postJson(route('admin.appearance.sections.store', 'default'), [
        'type' => 'brand',
        'name' => 'Custom typography',
    ])->assertOk()->json('section.id');

    $media = route('admin.appearance.sections.media', $id);
    postJson($media, ['kind' => 'font', 'file' => UploadedFile::fake()->create('font.woff', 1)])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('file');

    $bytes = file_get_contents(base_path('packages/Webkul/Shop/src/Resources/assets/fonts/bagisto-shop.woff'));
    $path = postJson($media, ['kind' => 'font', 'file' => UploadedFile::fake()->createWithContent('font.woff', $bytes)])
        ->assertOk()
        ->assertJsonPath('type', 'font')
        ->json('path');

    postJson(route('admin.appearance.sections.draft', $id), [
        'options' => ['body_font_file' => $path, 'heading_font_file' => 'https://example.org/foreign.woff'],
    ])->assertOk();

    get(route('shop.appearance.preview', ['theme' => 'default']))
        ->assertOk()
        ->assertSee('font-family: StorefrontBody', false)
        ->assertSee($path, false)
        ->assertDontSee('https://example.org/foreign.woff');

    get(route('shop.home.index'))->assertDontSee('font-family: StorefrontBody', false);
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
                'order' => ['price', 'title'],
                'price' => ['align' => 'right', 'align_mobile' => 'center', 'spacing_mobile' => 6],
                'action' => ['background' => '#f5da45', 'font_size_mobile' => '16'],
            ],
            'account_appearance' => [
                'submit' => ['background' => '#182273', 'radius' => 12],
            ],
        ],
    ])->assertOk();

    get(route('admin.appearance.sections.fields', $id))
        ->assertOk()
        ->assertJsonPath('options.cards_appearance.order.0', 'price')
        ->assertJsonPath('options.cards_appearance.price.align_mobile', 'center')
        ->assertJsonPath('options.catalog_appearance.title.font_size', 44)
        ->assertJsonPath('options.catalog_appearance.title.font_size_mobile', null)
        ->assertJsonMissingPath('options.catalog_appearance.unknown');

    $search = route('shop.search.index');
    $preview = route('shop.search.index', ['design_preview' => 1]);

    get($search)->assertDontSee('color: #168440', false);

    get($preview)->assertOk()
        ->assertSee('color: #168440; --storefront-font-size-desktop: 2.75rem; border-radius: 0px', false)
        ->assertSee('--storefront-align: end; --storefront-align-mobile: center; --storefront-spacing-mobile: 6px', false)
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

it('stages commercial labels alongside contact blocks and restores their translated defaults', function () {
    $this->loginAsAdmin();

    $id = postJson(route('admin.appearance.sections.store', 'default'), [
        'type' => 'native_layout',
        'name' => 'Commercial labels',
    ])->assertOk()->json('section.id');

    postJson(route('admin.appearance.sections.publish', 'default'))->assertOk();

    postJson(route('admin.appearance.sections.draft', $id), [
        'options' => [
            'contact_appearance' => [
                'label_title' => 'Hablemos de tu pedido',
                'label_intro' => "Envianos\n tu consulta & comentarios",
                'label_unknown' => 'Not a registered label',
            ],
            'header_appearance' => [
                'label_search_hint' => str_repeat('á', 100),
                'navigation_links' => [
                    ['title' => 'Menú de fin de semana', 'url' => '/search'],
                    ['title' => 'Catálogo seleccionado', 'url' => '/contact-us'],
                    ['title' => 'Descarte', 'url' => "java\nscript:void(0)"],
                ],
            ],
            'success_appearance' => ['label_thanks' => 'Gracias por elegirnos'],
            'compare_appearance' => ['label_empty' => 'Agregá algo para comparar'],
            'cart_appearance' => ['label_empty' => 'Explorá antes de llenar la bolsa'],
            'product_appearance' => ['label_add_to_cart' => ['invalid']],
        ],
    ])->assertOk();

    $block = postJson(route('admin.appearance.sections.store', 'default'), [
        'type' => 'static_content',
        'name' => 'Contact campaign',
    ])->assertOk()->json('section.id');

    postJson(route('admin.appearance.sections.draft', $block), [
        'options' => [
            'placement' => 'contact',
            'page_path' => 'contact-us',
            'html' => '<p>Consultas para tu próxima compra</p>',
        ],
    ])->assertOk();

    get(route('admin.appearance.sections.fields', $id))
        ->assertOk()
        ->assertJsonPath('options.contact_appearance.label_intro', 'Envianos tu consulta & comentarios')
        ->assertJsonPath('options.header_appearance.label_search_hint', str_repeat('á', 90))
        ->assertJsonCount(2, 'options.header_appearance.navigation_links')
        ->assertJsonPath('options.product_appearance.label_add_to_cart', '')
        ->assertJsonMissingPath('options.contact_appearance.label_unknown');

    $contact = route('shop.home.contact_us');

    get(route('shop.compare.index', ['design_preview' => '1']))
        ->assertOk()->assertSee('Agregá algo para comparar');
    get(route('shop.compare.index'))->assertOk()->assertDontSee('Agregá algo para comparar');

    get(route('shop.checkout.cart.index', ['design_preview' => '1']))
        ->assertOk()->assertSee('Explorá antes de llenar la bolsa');
    get(route('shop.checkout.cart.index'))->assertOk()->assertDontSee('Explorá antes de llenar la bolsa');

    get($contact)->assertOk()->assertDontSee('Hablemos de tu pedido');
    get(route('shop.checkout.onepage.success'))->assertRedirect(route('shop.checkout.cart.index'));
    $preview = route('shop.checkout.onepage.success', ['design_preview' => '1']);

    $this->withSession(['order_id' => -1]);
    get($preview)->assertOk()
        ->assertSee('Gracias por elegirnos')
        ->assertSee('000000')
        ->assertSessionHas('order_id', -1)
        ->assertHeader('Cache-Control', 'no-store, private');

    get(route('shop.home.contact_us', ['design_preview' => 1]))
        ->assertOk()
        ->assertSee('Hablemos de tu pedido')
        ->assertSee('Envianos tu consulta & comentarios')
        ->assertSee('Consultas para tu próxima compra');

    postJson(route('admin.appearance.sections.publish', 'default'))->assertOk();

    get($contact)->assertOk()
        ->assertSee('Hablemos de tu pedido')
        ->assertSeeInOrder(['Menú de fin de semana', 'Catálogo seleccionado'])
        ->assertDontSee('Descarte');
    get(route('shop.home.index'))->assertOk()->assertDontSee('Hablemos de tu pedido');

    post(route('admin.appearance.sections.restore', 'default'), ['confirmed' => '1'])->assertRedirect();

    get($contact)->assertOk()
        ->assertDontSee('Hablemos de tu pedido')
        ->assertDontSee('Menú de fin de semana');
});

it('uses menu aliases only for navigation and restricts confirmation images to uploads owned by the design section', function () {
    $this->loginAsAdmin();
    $channel = core()->getCurrentChannel();
    $category = Category::factory()->create(['parent_id' => $channel->root_category_id, 'status' => 1]);
    $outside = Category::factory()->create(['parent_id' => null, 'status' => 1]);

    $id = postJson(route('admin.appearance.sections.store', 'default'), [
        'type' => 'native_layout',
        'name' => 'Menu aliases and confirmation image',
    ])->assertOk()->json('section.id');

    postJson(route('admin.appearance.sections.publish', 'default'))->assertOk();

    $fields = get(route('admin.appearance.sections.fields', $id))->assertOk()->json('schema');
    $header = collect($fields)->firstWhere('key', 'header_appearance');
    $aliases = collect($header['fields'])->firstWhere('key', 'category_aliases');
    $available = $aliases['fields'][0]['options'];

    expect($available)->toHaveKey($category->id)->not->toHaveKey($outside->id);

    $image = post(route('admin.appearance.sections.media', $id), [
        'file' => UploadedFile::fake()->image('confirmation.png', 40, 20),
    ])->assertOk()->json('path');
    $preview = route('shop.checkout.onepage.success', ['design_preview' => '1']);

    postJson(route('admin.appearance.sections.draft', $id), [
        'options' => ['success_appearance' => ['illustration' => 'themes/default/sections/99999/other.webp']],
    ])->assertOk();

    get(route('admin.appearance.sections.fields', $id))->assertJsonPath('options.success_appearance.illustration', '');

    postJson(route('admin.appearance.sections.draft', $id), [
        'options' => [
            'header_appearance' => ['category_aliases' => [
                ['category_id' => $category->id, 'title' => 'QA independent menu title'],
                ['category_id' => '-2', 'title' => 'Invalid category'],
            ]],
            'success_appearance' => ['illustration' => $image, 'illustration_alt' => 'QA confirmation image'],
        ],
    ])->assertOk();

    get(route('shop.home.index'))->assertOk()->assertDontSee('QA independent menu title');
    get($preview)->assertOk()->assertSee($image)->assertSee('QA confirmation image')->assertSee('QA independent menu title');

    postJson(route('admin.appearance.sections.publish', 'default'))->assertOk();
    get(route('shop.home.index'))->assertOk()->assertSee('QA independent menu title');
    getJson(route('shop.api.categories.tree'))->assertOk()->assertDontSee('QA independent menu title');

    post(route('admin.appearance.sections.restore', 'default'), ['confirmed' => '1'])->assertRedirect();
    get($preview)->assertOk()->assertSee('thank-you')->assertDontSee('QA independent menu title');
});

it('renders only the applicable special product group and styles the cookie notice without replacing its actions', function () {
    $this->setConfig([
        'general.gdpr.settings.enabled' => 1,
        'general.gdpr.cookie.enabled' => 1,
    ]);

    $bundle = $this->createProduct('bundle');
    $configured = $this->createBundleProduct();
    $configured->bundle_options()->update(['product_id' => $bundle->id]);
    $downloadable = $this->createDownloadableProduct();
    $this->loginAsAdmin();

    $id = postJson(route('admin.appearance.sections.store', 'default'), [
        'type' => 'native_layout',
        'name' => 'Product groups and cookie styles',
    ])->assertOk()->json('section.id');

    postJson(route('admin.appearance.sections.draft', $id), [
        'options' => [
            'product_appearance' => [
                'bundle_options' => ['title' => 'Build your kit', 'surface' => ['background' => '#aaccbb']],
                'downloadable_options' => ['title' => 'Choose your downloads'],
            ],
            'header_appearance' => [
                'cookie_panel' => ['background' => '#bbccaa'],
                'cookie_action' => ['background' => '#334455'],
            ],
        ],
    ])->assertOk();

    $preview = fn ($product) => route('shop.product_or_category.index', [
        'fallbackPlaceholder' => $product->url_key,
        'design_preview' => '1',
    ]);

    get($preview($bundle))->assertOk()
        ->assertSee('Build your kit')->assertSee('background-color: #aaccbb', false)
        ->assertDontSee('Choose your downloads')
        ->assertSee('background-color: #bbccaa', false)
        ->assertSee('background-color: #334455', false)
        ->assertSee('@click="createCookie()"', false)
        ->assertSee('@click="rejectCookie()"', false);

    get($preview($downloadable))->assertOk()->assertSee('Choose your downloads')->assertDontSee('Build your kit');

    get(route('shop.product_or_category.index', $bundle->url_key))->assertOk()
        ->assertDontSee('Build your kit')->assertDontSee('background-color: #bbccaa', false);
});

it('uses the published mail palette of the recipient channel and language', function () {
    $default = core()->getCurrentChannel();
    $channel = Channel::factory()->create(['theme' => 'default']);
    $customer = Customer::factory()->create(['channel_id' => $channel->id]);
    $otherCustomer = Customer::factory()->create(['channel_id' => $default->id]);
    $repository = app(SectionRepository::class);
    $brand = $repository->create([
        'channel_id' => $channel->id,
        'theme_code' => 'default',
        'type' => 'brand',
        'name' => 'Mail identity',
        'status' => true,
    ]);

    $repository->saveDraft($brand->id, 'en', [
        'mail_brand' => '1',
        'palette' => 'cobalt',
        'mail_intro' => 'General company introduction',
        'mail_signature' => 'General signature',
        'mail_templates' => [
            'customer_registration' => ['subject' => "QA receipt\r\nBcc: literal", 'intro' => 'Buyer & seller'],
            'unknown' => ['subject' => 'Ignored subject'],
        ],
    ]);
    $repository->saveDraft($brand->id, 'es', [
        'mail_brand' => '1',
        'palette' => 'forest',
        'mail_templates' => ['customer_registration' => ['subject' => 'Alta en QA', 'intro' => 'Saludo del comercio']],
    ]);
    request()->attributes->set(SectionRepository::PREVIEWING, true);

    $render = fn ($recipient, $locale) => (new RegistrationNotification($recipient))->locale($locale)->render();

    expect($render($customer, 'en'))->not->toContain('#153c92');

    $repository->publishDesign($channel->id, 'default');

    expect($render($customer, 'en'))->toContain('border-top: 4px solid #153c92', 'background-color: #f4f7ff')
        ->and($render($customer, 'es'))->toContain('border-top: 4px solid #1e4834')->not->toContain('#153c92')
        ->and($render($otherCustomer, 'en'))->not->toContain('#153c92', '#1e4834');

    expect($render($customer, 'en'))->toContain('Buyer &amp; seller', 'General signature')
        ->not->toContain('General company introduction');
    expect($render($customer, 'es'))->toContain('Saludo del comercio');
    expect($render($otherCustomer, 'en'))->not->toContain('Buyer &amp; seller');
    expect((new RegistrationNotification($customer))->envelope()->subject)->toBe('QA receipt Bcc: literal');
    expect(app(Brand::class)->publishedOptionsFor($channel, 'en')['mail_templates'])->not->toHaveKey('unknown');

    $repository->saveDraft($brand->id, 'en', [
        'mail_brand' => '1',
        'palette' => 'terracotta',
        'mail_templates' => ['customer_registration' => ['subject' => 'Private QA subject']],
    ]);

    expect((new RegistrationNotification($customer))->envelope()->subject)->toBe('QA receipt Bcc: literal');

    expect($render($customer, 'en'))->toContain('#153c92')->not->toContain('#843721');
});

it('styles grouped, configurable and booking product controls while their native options still render', function () {
    $grouped = $this->createProduct('grouped');
    $associated = $this->createGroupedProduct();
    $associated->grouped_products()->update(['product_id' => $grouped->id]);
    $configurable = $this->createProduct('configurable');
    $variants = $this->createConfigurableProduct();
    $variants->variants()->update(['parent_id' => $configurable->id]);
    $booking = $this->createProduct('booking');
    app(BookingProductRepository::class)->create([
        'product_id' => $booking->id,
        'type' => 'default',
        'qty' => 8,
        'available_every_week' => true,
        'booking_type' => 'one',
    ]);

    $this->loginAsAdmin();
    $id = postJson(route('admin.appearance.sections.store', 'default'), [
        'type' => 'native_layout',
        'name' => 'Product controls',
    ])->assertOk()->json('section.id');

    postJson(route('admin.appearance.sections.draft', $id), [
        'options' => ['product_appearance' => [
            'grouped_options' => ['title' => 'Build your group'],
            'configurable_options' => ['title' => 'Choose your variation'],
            'booking_options' => ['title' => 'Choose your reservation', 'surface' => ['background' => '#ddccee']],
        ]],
    ])->assertOk();

    foreach ([
        [$grouped, 'Build your group', 'qty['.$grouped->grouped_products()->firstOrFail()->associated_product_id.']'],
        [$configurable, 'Choose your variation', '<v-product-configurable-options'],
        [$booking, 'Choose your reservation', '<v-booking-information'],
    ] as [$product, $title, $component]) {
        get(route('shop.product_or_category.index', [
            'fallbackPlaceholder' => $product->url_key,
            'design_preview' => '1',
        ]))->assertOk()->assertSee($title)->assertSee($component, false);
    }
});

it('previews address screens with synthetic data and keeps buyer routes guarded', function () {
    $routes = [
        'shop.customers.account.index',
        'shop.customers.account.addresses.index',
        'shop.appearance.preview_addresses_empty',
        'shop.customers.account.addresses.create',
        'shop.appearance.preview_addresses_edit',
    ];

    foreach ($routes as $name) {
        get(route($name, ['design_preview' => '1']))->assertForbidden();
    }

    $this->loginAsAdminWithPermissions(['dashboard']);
    get(route('shop.appearance.preview_addresses_edit', ['design_preview' => '1']))->assertForbidden();

    $this->loginAsAdminWithPermissions(['appearance.sections']);
    foreach ($routes as $name) {
        get(route($name, ['design_preview' => '1']))->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')->assertSee('<div inert>', false);
    }

    get(route('shop.customers.account.addresses.index', ['design_preview' => '1']))->assertSee('18 de Julio 1000');
    get(route('shop.appearance.preview_addresses_empty', ['design_preview' => '1']))->assertDontSee('18 de Julio 1000');
    get(route('shop.appearance.preview_addresses_edit', ['design_preview' => '1']))->assertSee('preview@example.test');
    get(route('shop.customers.account.addresses.edit', ['id' => 1, 'design_preview' => '1']))
        ->assertRedirect(route('shop.customer.session.index'));
    post(route('shop.customers.account.addresses.store', ['design_preview' => '1']))
        ->assertRedirect(route('shop.customer.session.index'));
});

it('previews a customized maintenance page with status 503 without changing channel availability', function () {
    $preview = route('shop.appearance.preview_maintenance', ['design_preview' => '1']);
    get($preview)->assertForbidden();

    $this->loginAsAdmin();
    $id = postJson(route('admin.appearance.sections.store', 'default'), [
        'type' => 'native_layout',
        'name' => 'Maintenance design',
    ])->assertOk()->json('section.id');

    postJson(route('admin.appearance.sections.draft', $id), [
        'options' => ['maintenance_appearance' => ['label_title' => 'We will be back soon']],
    ])->assertOk();

    get($preview)->assertServiceUnavailable()
        ->assertHeader('Cache-Control', 'no-store, private')
        ->assertSee('We will be back soon')
        ->assertSee(trans('shop::app.errors.503.description'));

    get(route('shop.home.index'))->assertOk()->assertDontSee('We will be back soon');
});

it('previews the 404 design without changing the public error status or copy', function () {
    config(['app.debug' => false]);
    app()->instance(
        ExceptionHandler::class,
        new Handler(app()),
    );

    $preview = route('shop.appearance.preview_not_found', ['design_preview' => '1']);
    $missing = route('shop.home.index').'/missing-commercial-landing';

    get($preview)->assertForbidden();

    $this->loginAsAdmin();

    $id = postJson(route('admin.appearance.sections.store', 'default'), [
        'type' => 'native_layout',
        'name' => '404 design',
    ])->assertOk()->json('section.id');

    postJson(route('admin.appearance.sections.draft', $id), [
        'options' => ['not_found_appearance' => [
            'label_title' => 'This collection has moved',
            'label_intro' => 'Discover our new arrivals.',
            'label_home' => 'Back to the shop',
        ]],
    ])->assertOk();

    get($preview)->assertNotFound()
        ->assertHeader('Cache-Control', 'no-store, private')
        ->assertSee('This collection has moved')
        ->assertSee('Back to the shop');

    get($missing)->assertNotFound()->assertDontSee('This collection has moved');

    postJson(route('admin.appearance.sections.publish', 'default'))->assertOk();

    get($missing)->assertNotFound()
        ->assertSee('This collection has moved')
        ->assertSee('Discover our new arrivals.');

    getJson($missing)->assertNotFound()
        ->assertJsonPath('error', trans('shop::app.errors.404.title'));

    post(route('admin.appearance.sections.restore', 'default'), ['confirmed' => '1'])->assertRedirect();

    get($missing)->assertNotFound()->assertDontSee('This collection has moved');
});

it('keeps commercial labels in their own draft channel and locale', function () {
    $this->loginAsAdmin();

    $host = core()->getCurrentChannel();
    $first = $host->default_locale;
    $second = Locale::factory()->create();
    $channel = Channel::factory()->create([
        'theme' => 'default',
        'root_category_id' => $host->root_category_id,
        'default_locale_id' => $first->id,
        'base_currency_id' => $host->base_currency_id,
    ]);
    $channel->locales()->sync([$first->id, $second->id]);
    $channel->currencies()->sync([$host->base_currency_id]);

    $id = postJson(route('admin.appearance.sections.store', [
        'code' => 'default',
        'channel' => $channel->code,
        'locale' => $first->code,
    ]), [
        'type' => 'native_layout',
        'name' => 'Localized commercial labels',
    ])->assertOk()->json('section.id');

    foreach ([$first->code => 'Selection for you', $second->code => 'Elegí tu selección'] as $locale => $text) {
        postJson(route('admin.appearance.sections.draft', ['id' => $id, 'locale' => $locale]), [
            'options' => ['cards_appearance' => ['label_action' => $text]],
        ])->assertOk();
    }

    $preview = [
        'design_preview' => '1',
        PreviewChannel::PARAMETER => $channel->code,
    ];

    foreach ([$first->code => 'Selection for you', $second->code => 'Elegí tu selección'] as $locale => $text) {
        core()->setCurrentChannel($host);
        get(route('shop.search.index', $preview + [PreviewChannel::LOCALE_PARAMETER => $locale]))
            ->assertOk()->assertSee($text);
    }

    core()->setCurrentChannel($host);
    get(route('shop.search.index'))
        ->assertOk()
        ->assertDontSee('Selection for you')
        ->assertDontSee('Elegí tu selección');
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

it('renders a slide and a gallery with a custom crop while leaving it out of the public page', function (string $layout) {
    $this->loginAsAdmin();

    $id = postJson(route('admin.appearance.sections.store', 'default'), [
        'type' => 'image_carousel',
        'name' => 'Framed catalog photo',
    ])->assertOk()->json('section.id');

    $photo = app(SectionRepository::class)->storeImage($id, UploadedFile::fake()->image('portrait.jpg', 600, 1000));

    postJson(route('admin.appearance.sections.draft', $id), [
        'options' => [
            'layout' => $layout,
            'images' => [['image' => $photo, 'focus_x' => -20, 'focus' => 85]],
        ],
    ])->assertOk();

    get(route('admin.appearance.sections.fields', $id))
        ->assertJsonPath('options.images.0.focus_x', 0)
        ->assertJsonPath('options.images.0.focus', 85);

    get(route('shop.appearance.preview', ['theme' => 'default']))
        ->assertOk()
        ->assertSee('0% 85%', false);

    get(route('shop.home.index'))->assertDontSee($photo, false);
})->with(['slider', 'grid']);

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

it('requires both creating and editing sections to stage a design on an active channel', function (array $permissions, int $status) {
    $this->loginAsAdminWithPermissions(['appearance', 'appearance.sections', ...$permissions]);

    postJson(route('admin.appearance.sections.apply_template', 'default'), ['template' => 'mesa'])
        ->assertStatus($status);
})->with([
    'create alone' => [['appearance.sections.create'], 401],
    'edit alone' => [['appearance.sections.edit'], 401],
    'both permissions' => [['appearance.sections.create', 'appearance.sections.edit'], 302],
]);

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

it('renders both configured purchase labels and the mobile gallery in a product preview', function () {
    $this->setConfig([
        'sales.checkout.shopping_cart.cart_page' => 1,
        'catalog.products.product_view_page.buy_now_button_display' => 1,
    ]);
    $product = $this->createSimpleProduct();
    $this->loginAsAdmin();

    $id = postJson(route('admin.appearance.sections.store', 'default'), [
        'name' => 'Product appearance',
        'type' => 'native_layout',
    ])->assertOk()->json('section.id');

    postJson(route('admin.appearance.sections.draft', $id), [
        'options' => ['product_appearance' => [
            'label_add_to_cart' => 'Add this QA item',
            'label_buy_now' => 'Buy this QA item',
        ]],
    ])->assertOk();

    get(route('shop.product_or_category.index', [
        'fallbackPlaceholder' => $product->url_key,
        'design_preview' => '1',
    ]))
        ->assertOk()
        ->assertSee('title="Add this QA item"', false)
        ->assertSee('title="Buy this QA item"', false)
        ->assertSee('v-on:error="$emit(', false);

    get(route('shop.product_or_category.index', $product->url_key))
        ->assertOk()
        ->assertDontSee('Add this QA item')
        ->assertDontSee('Buy this QA item');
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

it('places blocks before and after catalog results with safe visual anchors and centered headings', function () {
    $this->loginAsAdmin();

    expect(SectionPlacement::anchor('#main'))->toBe('')
        ->and(SectionPlacement::anchor('#app'))->toBe('')
        ->and(SectionPlacement::anchor(' #Ofertas de Otoño 2026! '))->toBe('ofertas-de-otono-2026');

    $beforeId = postJson(route('admin.appearance.sections.store', 'default'), [
        'name' => 'Before search hero',
        'type' => 'hero',
    ])->assertOk()->json('section.id');

    $afterId = postJson(route('admin.appearance.sections.store', 'default'), [
        'name' => 'After search note',
        'type' => SectionTypeEnum::STATIC_CONTENT->value,
    ])->assertOk()->json('section.id');

    $layoutId = postJson(route('admin.appearance.sections.store', 'default'), [
        'name' => 'Catalog layout alignment',
        'type' => 'native_layout',
    ])->assertOk()->json('section.id');

    postJson(route('admin.appearance.sections.draft', $beforeId), [
        'options' => [
            'title' => 'Before Search Results Banner',
            'placement' => 'catalog',
            'placement_position' => 'before',
            'anchor' => '#Ofertas de Temporada',
        ],
    ])->assertOk();

    postJson(route('admin.appearance.sections.draft', $afterId), [
        'options' => [
            'html' => '<p>After Search Results FAQ</p>',
            'placement' => 'catalog',
            'placement_position' => 'after',
            'anchor' => '#faq-busqueda',
        ],
    ])->assertOk();

    postJson(route('admin.appearance.sections.draft', $layoutId), [
        'options' => [
            'catalog_appearance' => [
                'title' => ['align' => 'center'],
            ],
        ],
    ])->assertOk();

    get(route('shop.search.index'))
        ->assertOk()
        ->assertDontSee('Before Search Results Banner')
        ->assertDontSee('After Search Results FAQ')
        ->assertDontSee('id="ofertas-de-temporada"', false)
        ->assertDontSee('text-align: center', false);

    get(route('shop.search.index', ['design_preview' => 1]))
        ->assertOk()
        ->assertSee('data-storefront-area="catalog"', false)
        ->assertSee('id="ofertas-de-temporada"', false)
        ->assertSee('id="faq-busqueda"', false)
        ->assertSee('text-align: center', false)
        ->assertSeeInOrder([
            'Before Search Results Banner',
            '<v-search>',
            'After Search Results FAQ',
        ], false);

    postJson(route('admin.appearance.sections.publish', 'default'))->assertOk();

    get(route('shop.search.index'))
        ->assertOk()
        ->assertSee('id="ofertas-de-temporada"', false)
        ->assertSee('id="faq-busqueda"', false)
        ->assertSee('text-align: center', false)
        ->assertSeeInOrder([
            'Before Search Results Banner',
            '<v-search>',
            'After Search Results FAQ',
        ], false);
});

it('falls back to the published brand logo in transactional emails only when mail branding is active', function () {
    Storage::fake('public');

    $channel = Channel::factory()->create(['theme' => 'default', 'logo' => null]);
    $customer = Customer::factory()->create(['channel_id' => $channel->id]);
    $repository = app(SectionRepository::class);

    $brand = $repository->create([
        'channel_id' => $channel->id,
        'theme_code' => 'default',
        'type' => 'brand',
        'name' => 'Email brand logo',
        'status' => true,
    ]);

    $logoPath = $repository->storeImage($brand->id, UploadedFile::fake()->image('brand.png', 160, 48));

    $repository->saveDraft($brand->id, 'en', [
        'mail_brand' => '1',
        'logo' => $logoPath,
    ]);

    $render = fn () => (new RegistrationNotification($customer))->locale('en')->render();

    expect($render())->not->toContain(basename($logoPath));

    $repository->publishDesign($channel->id, 'default');

    expect($render())->toContain(basename($logoPath));
});

// ============================================================================
// Responsive Hero Controls
// ============================================================================

it('round trips responsive cover settings and rejects unknown alignment values', function () {
    $hero = app(Hero::class);
    $options = $hero->sanitize([
        'design' => 'orilla',
        'layout' => 'overlay',
        'align_x' => 'center',
        'align_y' => 'end',
        'mobile_align_x' => 'start',
        'mobile_align_y' => 'inherit;position:absolute',
        'mobile_focus' => 120,
        'mobile_focus_x' => 0,
        'inset' => 25,
        'mobile_inset' => 0,
    ]);

    expect($hero->prepareForEditor($options))->toMatchArray([
        'layout' => 'overlay',
        'align_x' => 'center',
        'align_y' => 'end',
        'mobile_align_x' => 'start',
        'mobile_align_y' => 'auto',
        'mobile_focus' => 100,
        'mobile_focus_x' => 0,
        'inset' => 25,
        'mobile_inset' => 0,
    ]);
});

it('keeps legible custom foregrounds and replaces low contrast pairs at render time', function () {
    $style = SectionAppearance::style(['section_background' => '#ffffff', 'section_foreground' => '#eeeeee']);
    $element = SectionAppearance::sanitizeElement(['background' => '#151515', 'foreground' => '#222222']);

    expect($style)->toHaveKey('--section-foreground: #000000', true)
        ->and(SectionAppearance::elementStyle($element))->toHaveKey('color: #ffffff', true)
        ->and(SectionAppearance::foreground('#ffffff', '#003366'))->toBe('#003366');
});
