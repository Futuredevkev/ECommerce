<?php

use Webkul\Shop\Http\Middleware\PreviewStorefrontPage;
use Webkul\Theme\Studio;
use Webkul\Theme\StudioTarget;

use function Pest\Laravel\get;
use function Pest\Laravel\postJson;

// ============================================================
// Composition Validation
// ============================================================

it('rejects unknown selectors, executable urls, unsafe styles and hidden business controls', function () {
    $layers = Studio::clean([
        ['type' => 'button', 'id' => 'a', 'url' => 'javascript:alert(1)', 'base' => ['color' => '#fff;display:none', 'position' => 'fixed']],
        ['type' => 'image', 'id' => 'b', 'url' => '//example.com/p.png'],
        ['type' => 'actions', 'id' => 'c', 'mobile' => ['hidden' => 1, 'opacity' => 0, 'color' => '#abcdef']],
        ['type' => 'text', 'id' => 'd', 'parent' => 'd', 'desktop' => ['width' => 999]],
        ['type' => 'text', 'id' => 'd'],
        ['type' => 'text', 'id' => '</style>'],
        ['type' => 'form', 'id' => 'e'],
    ]);

    expect($layers)->toHaveCount(4)
        ->and($layers[0]['url'])->toBe('')
        ->and($layers[0]['base'])->toBe([])
        ->and($layers[1]['url'])->toBe('')
        ->and($layers[2]['mobile'])->toBe(['color' => '#abcdef'])
        ->and($layers[3]['parent'])->toBe('')
        ->and($layers[3]['desktop'])->toBe(['width' => 100])
        ->and(Studio::clean($layers))->toBe($layers);
});

it('publishes responsive nested layers only on their selected pages', function () {
    $this->loginAsAdmin();

    $id = postJson(route('admin.appearance.sections.store', 'default'), [
        'type' => 'native_layout',
        'name' => 'Composition',
    ])->assertOk()->json('section.id');

    postJson(route('admin.appearance.sections.draft', $id), [
        'options' => ['studio' => [
            ['type' => 'columns', 'id' => 'group', 'path' => '/search'],
            ['type' => 'text', 'parent' => 'group', 'id' => 'child', 'text' => '<script>studioTest</script>', 'base' => ['width' => 60], 'mobile' => ['width' => 90]],
            ['type' => 'text', 'id' => 'global', 'text' => 'Shared studio text'],
        ]],
    ])->assertOk();

    get(route('shop.search.index'))->assertDontSee('Shared studio text');
    get(route('shop.search.index', ['design_preview' => 1]))->assertOk()
        ->assertSee('Shared studio text')
        ->assertSee('&lt;script&gt;studioTest&lt;/script&gt;', false)
        ->assertSee('width:60%!important', false)
        ->assertSee('width:90%!important', false);

    postJson(route('admin.appearance.sections.publish', 'default'))->assertOk();
    get(route('shop.search.index'))->assertSee('studioTest');
    get(route('shop.customer.session.index'))->assertSee('Shared studio text')->assertDontSee('studioTest');
});

it('scopes current and saved media to the owning layout', function () {
    $image = ['id' => 'photo', 'type' => 'image', 'url' => 'themes/default/sections/11/example.webp'];
    $versions = [['name' => 'Example', 'layers' => [$image]]];

    expect(Studio::clean([$image], 'themes/default/sections/11/')[0]['url'])->toBe($image['url'])
        ->and(Studio::versions($versions, 'themes/default/sections/12/')[0]['layers'][0]['url'])->toBe('')
        ->and(Studio::clean([$image], 'themes/default/sections/12/')[0]['url'])->toBe('');
});

// ============================================================
// Native Elements
// ============================================================

it('compiles a specific visual address and discards malformed addresses or unsafe declarations', function () {
    $layer = [
        'id' => 'name',
        'type' => 'element',
        'address' => 'page/div:1/form:2/input:3',
        'base' => ['color' => '#135790', 'hidden' => 1, 'order' => -10, 'height' => 0, 'opacity' => 0],
        'mobile' => ['font-size' => 200],
    ];

    expect(StudioTarget::selector($layer['address']))->toBe('[data-studio-root="page"] > div:nth-of-type(1) > form:nth-of-type(2) > input:nth-of-type(3)')
        ->and(StudioTarget::selector('section-18.card-22/span:1'))->toBe('[data-studio-root="section-18"] [data-studio-root="card-22"] > span:nth-of-type(1)')
        ->and(StudioTarget::selector('page.header'))->toBeNull()
        ->and(Studio::clean([$layer])[0]['base'])->toBe(['color' => '#135790'])
        ->and(Studio::css([$layer]))->toContain('font-size:48px!important')
        ->and(Studio::css([$layer]))->not->toContain('display:none');

    foreach ([null, [], 'head', 'page/style:1', 'header/input:0', 'footer/div:1,body', 'card-2/div:1</style>', 'page'.str_repeat('/div:1', 49)] as $address) {
        expect(Studio::clean([array_replace($layer, compact('address'))]))->toBeEmpty();
    }
});

it('cascades global, family and page layers without crossing catalog boundaries', function () {
    $layers = Studio::clean([
        ['id' => 'item', 'type' => 'product-total', 'path' => '/pizza', 'mobile' => ['order' => -1]],
        ['id' => 'family', 'type' => 'product-name', 'path' => '@product', 'desktop' => ['order' => 2]],
        ['id' => 'all', 'type' => 'header'],
        ['id' => 'invalid', 'type' => 'header', 'path' => '@invalid'],
    ]);

    expect(StudioTarget::layers($layers, 'product', '/pizza')->pluck('id')->all())->toBe(['all', 'family', 'item'])
        ->and(StudioTarget::layers($layers, 'product', '/coffee')->pluck('id')->all())->toBe(['all', 'family'])
        ->and(StudioTarget::layers($layers, 'category', '/food')->pluck('id')->all())->toBe(['all'])
        ->and(Studio::css($layers))->toContain('order:-1!important', 'order:2!important');
});

it('keeps only supported product collection filters', function () {
    $layers = Studio::clean([
        ['id' => 'a', 'type' => 'products', 'category' => '42', 'filter' => 'featured', 'limit' => 12],
        ['id' => 'b', 'type' => 'carousel', 'category' => '-5', 'filter' => 'channel_id', 'limit' => 999],
    ]);

    expect($layers[0])->toMatchArray(['category' => 42, 'filter' => 'featured', 'limit' => 12])
        ->and($layers[1])->toMatchArray(['category' => 0, 'filter' => '', 'limit' => 0]);
});

// ============================================================
// Protected Screen Previews
// ============================================================

it('lists each protected preview and the error page once in the page picker', function () {
    $this->loginAsAdmin();

    $html = get(route('admin.appearance.sections.index', ['code' => 'default']))
        ->assertOk()
        ->getContent();

    foreach (['appearance-preview/not-found', 'appearance-preview/maintenance', ...array_keys(PreviewStorefrontPage::SCREENS)] as $screen) {
        expect(substr_count($html, '<option value="/'.$screen.'">'))->toBe(1);
    }
});

it('keeps simulated screens behind the appearance permission', function () {
    $url = route('shop.appearance.preview_screen', ['screen' => 'customer/account/orders']);

    get($url)->assertNotFound();
    get($url.'?design_preview=1')->assertForbidden();

    $this->loginAsAdmin();

    foreach (array_keys(PreviewStorefrontPage::SCREENS) as $screen) {
        get(route('shop.appearance.preview_screen', ['screen' => $screen, 'design_preview' => 1]))->assertOk();
    }

    get(route('shop.appearance.preview_screen', ['screen' => 'unknown', 'design_preview' => 1]))->assertNotFound();
});
