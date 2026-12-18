<?php

use Webkul\Shop\Http\Middleware\PreviewStorefrontPage;
use Webkul\Theme\Studio;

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
// Protected Screen Previews
// ============================================================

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
