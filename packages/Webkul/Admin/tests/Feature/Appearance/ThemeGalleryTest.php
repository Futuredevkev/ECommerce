<?php

use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Webkul\Core\Models\Channel;
use Webkul\Core\Repositories\ChannelRepository;
use Webkul\Theme\Models\Section;
use Webkul\Theme\Repositories\SectionRepository;
use Webkul\Theme\StorefrontTemplates;
use Webkul\Theme\ThemeCatalog;

use function Pest\Laravel\get;
use function Pest\Laravel\getJson;
use function Pest\Laravel\postJson;

// ============================================================================
// Gallery
// ============================================================================

it('should render the theme gallery', function () {
    $this->loginAsAdmin();

    get(route('admin.appearance.themes.index'))
        ->assertOk()
        ->assertSee(trans('admin::app.appearance.themes.index.title'))
        ->assertSee('Default');
});

// ============================================================================
// Catalog Status
// ============================================================================

it('should mark the theme a channel runs as active', function () {
    $channel = core()->getDefaultChannel();

    $channel->theme = 'default';

    $channel->save();

    $theme = app(ThemeCatalog::class)->find('default');

    expect($theme['status'])->toBe(ThemeCatalog::STATUS_ACTIVE);

    expect(collect($theme['active_on'])->pluck('id'))->toContain($channel->id);
});

it('should exclude unconfigured marketplace themes from the catalog', function () {
    $all = app(ThemeCatalog::class)->all();

    expect($all)->not->toBeEmpty()
        ->and($all->every(fn ($theme) => $theme['is_installed']))->toBeTrue()
        ->and($all->pluck('code'))->not->toContain('fashion', 'breeze', 'commercia', 'adornments', 'perfume', 'electronic', 'elvix', 'autrivo', 'waggin');
});

// ============================================================================
// Impact Report
// ============================================================================

it('should report how many customizations a theme switch would leave behind', function () {
    $channel = Channel::factory()->create(['theme' => 'default']);

    Section::factory()->count(3)->create([
        'channel_id' => $channel->id,
        'theme_code' => 'default',
    ]);

    $this->loginAsAdmin();

    getJson(route('admin.appearance.themes.impact', 'fashion').'?channel_ids[]='.$channel->id)
        ->assertOk()
        ->assertJsonPath('impact.0.channel_id', $channel->id)
        ->assertJsonPath('impact.0.current_theme', config('themes.shop.default.name'))
        ->assertJsonPath('impact.0.customizations', 3);
});

// ============================================================================
// Activation
// ============================================================================

it('should activate an installed theme on a channel', function () {
    $channel = Channel::factory()->create(['theme' => 'something-else']);

    $this->loginAsAdmin();

    postJson(route('admin.appearance.themes.activate', 'default'), [
        'channel_ids' => [$channel->id],
    ])->assertOk();

    expect($channel->fresh()->theme)->toBe('default');
});

it('should announce a channel update so the channel and page caches are dropped', function () {
    $channel = Channel::factory()->create(['theme' => 'something-else']);

    Event::fake();

    $this->loginAsAdmin();

    postJson(route('admin.appearance.themes.activate', 'default'), [
        'channel_ids' => [$channel->id],
    ])->assertOk();

    Event::assertDispatched('core.channel.update.before');

    Event::assertDispatched('core.channel.update.after');
});

it('should read back the newly activated theme rather than a cached one', function () {
    $channel = Channel::factory()->create(['theme' => 'something-else']);

    app(ChannelRepository::class)->find($channel->id);

    $this->loginAsAdmin();

    postJson(route('admin.appearance.themes.activate', 'default'), [
        'channel_ids' => [$channel->id],
    ])->assertOk();

    expect(app(ChannelRepository::class)->find($channel->id)->theme)->toBe('default');
});

it('should refuse to activate a theme that is not installed', function () {
    $channel = Channel::factory()->create(['theme' => 'default']);

    $this->loginAsAdmin();

    postJson(route('admin.appearance.themes.activate', 'fashion'), [
        'channel_ids' => [$channel->id],
    ])->assertNotFound();

    expect($channel->fresh()->theme)->toBe('default');
});

it('should reject an activation without a valid channel', function () {
    $this->loginAsAdmin();

    postJson(route('admin.appearance.themes.activate', 'default'), [
        'channel_ids' => [99999],
    ])->assertUnprocessable();
});

it('should activate a theme on several channels at once', function () {
    $first = Channel::factory()->create(['theme' => 'something-else']);

    $second = Channel::factory()->create(['theme' => 'something-else']);

    $this->loginAsAdmin();

    postJson(route('admin.appearance.themes.activate', 'default'), [
        'channel_ids' => [$first->id, $second->id],
    ])->assertOk();

    expect($first->fresh()->theme)->toBe('default');

    expect($second->fresh()->theme)->toBe('default');
});

it('should reject an activation with no channel selected', function () {
    $this->loginAsAdmin();

    postJson(route('admin.appearance.themes.activate', 'default'), [
        'channel_ids' => [],
    ])->assertUnprocessable();
});

// ============================================================================
// Impact Report
// ============================================================================

it('should leave a channel already on the theme out of the impact report', function () {
    $channel = Channel::factory()->create(['theme' => 'default']);

    Section::factory()->count(2)->create([
        'channel_id' => $channel->id,
        'theme_code' => 'default',
    ]);

    $this->loginAsAdmin();

    getJson(route('admin.appearance.themes.impact', 'default').'?channel_ids[]='.$channel->id)
        ->assertOk()
        ->assertJsonCount(0, 'impact');
});

// ============================================================================
// Catalog Details
// ============================================================================

it('should keep only installed themes without paid marketplace listings', function () {
    $marketplace = app(ThemeCatalog::class)
        ->all()
        ->reject(fn ($theme) => $theme['is_installed']);

    expect($marketplace)->toBeEmpty();
});

it('should serve the bundled screenshot of an installed theme from the admin build', function () {
    $theme = app(ThemeCatalog::class)->find('default');

    expect($theme['screenshot'])->toContain('themes/admin/default/build/')
        ->and($theme['screenshot'])->toEndWith('.jpg');
});

// ============================================================================
// Theme Codes
// ============================================================================

it('should give every catalog theme a single, well formed code', function () {
    $codes = collect(require base_path('packages/Webkul/Theme/src/Resources/catalog.php'))->pluck('code');

    expect($codes->filter()->count())->toBe($codes->count())
        ->and($codes->duplicates())->toBeEmpty();

    foreach ($codes as $code) {
        expect($code)->toMatch('/^[a-z0-9]+(-[a-z0-9]+)*$/');
    }
});

it('should list every theme this installation registers under the code it is registered with', function () {
    $catalog = app(ThemeCatalog::class);

    expect($catalog->isInstalled(config('themes.shop-default')))->toBeTrue();

    foreach (array_keys(config('themes.shop')) as $code) {
        $theme = $catalog->find($code);

        expect($theme)->not->toBeNull()
            ->and($theme['is_installed'])->toBeTrue()
            ->and($catalog->isInstalled($code))->toBeTrue();
    }
});

// ============================================================================
// Impact Report
// ============================================================================

it('should name the channel current theme in the impact report by its catalog name', function () {
    $channel = Channel::factory()->create(['theme' => 'default']);

    Section::factory()->create([
        'channel_id' => $channel->id,
        'theme_code' => 'default',
    ]);

    $this->loginAsAdmin();

    getJson(route('admin.appearance.themes.impact', 'fashion').'?channel_ids[]='.$channel->id)
        ->assertOk()
        ->assertJsonPath('impact.0.current_theme', app(ThemeCatalog::class)->find('default')['name']);
});

// ============================================================================
// Built-In Storefronts
// ============================================================================

it('publishes sample photos when creating a channel with a built-in theme', function () {
    $channel = core()->getDefaultChannel();
    $channel->theme = 'atelier';

    Event::dispatch('core.channel.create.after', $channel);

    $sections = app(SectionRepository::class)->getRenderable($channel->id, 'atelier');

    expect($sections->contains('type', 'image_carousel'))->toBeTrue()
        ->and(Storage::exists($sections->firstWhere('type', 'hero')->options['image']))->toBeTrue();
});

it('initializes a storefront once and keeps its published layout across switches', function (string $mode) {
    $channel = core()->getDefaultChannel();
    $this->loginAsAdmin();
    $repository = app(SectionRepository::class);
    $activate = fn ($code, $mode) => postJson(route('admin.appearance.themes.activate', $code), [
        'channel_ids' => [$channel->id],
        'mode' => $mode,
    ])->assertOk();

    $activate('mesa', $mode);
    $sections = $repository->getRenderable($channel->id, 'mesa');
    $hero = $sections->firstWhere('type', 'hero');

    expect($channel->fresh()->theme)->toBe('mesa')
        ->and($repository->hasPreviousDesign($channel->id, 'mesa'))->toBeFalse()
        ->and($hero === null)->toBe($mode === 'empty')
        ->and($sections->contains('type', 'image_carousel'))->toBe($mode === 'photos');

    if ($mode === 'photos') {
        expect(Storage::exists($hero->options['image']))->toBeTrue();
    }

    $activate('default', 'catalog');
    $activate('mesa', 'empty');

    expect($repository->getRenderable($channel->id, 'mesa')->pluck('id')->all())->toBe($sections->pluck('id')->all());
})->with(['photos', 'catalog', 'empty']);

it('ships a desktop preview, mobile preview and cover for every registered design', function () {
    $designs = StorefrontTemplates::DESIGNS;
    expect($designs)->toHaveCount(24);

    foreach (array_keys($designs) as $code) {
        expect(app(ThemeCatalog::class)->isInstalled($code))->toBeTrue();

        foreach ([$code, "previews/$code", "previews/$code-mobile"] as $asset) {
            expect(is_file(public_path("themes/shop/designs/$asset.webp")))->toBeTrue();
        }
    }
});
