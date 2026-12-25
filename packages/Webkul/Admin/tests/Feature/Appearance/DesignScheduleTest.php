<?php

use Carbon\CarbonImmutable;
use Webkul\Theme\Enums\SectionTypeEnum;
use Webkul\Theme\Models\DesignSchedule;
use Webkul\Theme\Models\Section;
use Webkul\Theme\Repositories\SectionRepository;

use function Pest\Laravel\artisan;
use function Pest\Laravel\delete;
use function Pest\Laravel\get;
use function Pest\Laravel\post;
use function Pest\Laravel\postJson;

/**
 * A live block of the default channel's design, with an edit waiting to be published.
 */
function blockWithDraft(string $draft = 'campaign'): Section
{
    $channel = core()->getDefaultChannel();

    $block = Section::factory()->create([
        'channel_id' => $channel->id,
        'theme_code' => $channel->theme,
        'type' => SectionTypeEnum::STATIC_CONTENT->value,
        'status' => 1,
    ]);

    $block->translateOrNew(app()->getLocale())->options = ['html' => '<p>usual</p>'];
    $block->save();

    app(SectionRepository::class)->saveDraft($block->id, app()->getLocale(), ['html' => "<p>{$draft}</p>"]);

    return $block;
}

/**
 * The text of a block the storefront shows.
 */
function publicText(Section $block): string
{
    return $block->fresh()->translate(app()->getLocale())->options['html'];
}

/**
 * Schedule the default channel's design, with dates in the channel's time zone.
 */
function scheduleDesign(string $publishAt, string $restoreAt = '')
{
    return post(route('admin.appearance.sections.schedule', core()->getDefaultChannel()->theme), ['publish_at' => $publishAt, 'restore_at' => $restoreAt]);
}

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2027-03-10 12:00:00', 'UTC'));

    core()->getDefaultChannel()->update(['timezone' => 'America/Montevideo']);

    $this->loginAsAdmin();
});

// ============================================================================
// Scheduled Publication
// ============================================================================

it('should publish the draft and bring back the previous design at the times of the channel', function () {
    $block = blockWithDraft();

    scheduleDesign('2027-03-10T10:00', '2027-03-10T11:00')->assertSessionHasNoErrors();

    get(route('admin.appearance.sections.index', $block->theme_code))->assertOk()->assertSee('America/Montevideo')->assertSee(trans('admin::storefront.schedule-cancel'));

    $this->travelTo(CarbonImmutable::parse('2027-03-10 12:59:00', 'UTC'));
    artisan('theme:publish-scheduled')->assertSuccessful();
    expect(publicText($block))->toContain('usual');

    $this->travelTo(CarbonImmutable::parse('2027-03-10 13:00:00', 'UTC'));
    artisan('theme:publish-scheduled')->assertSuccessful();
    expect(publicText($block))->toContain('campaign');

    $this->travelTo(CarbonImmutable::parse('2027-03-10 14:00:00', 'UTC'));
    artisan('theme:publish-scheduled')->assertSuccessful();
    expect(publicText($block))->toContain('usual')
        ->and(DesignSchedule::query()->count())->toBe(0);
});

it('should not undo a design published by hand after the scheduled one', function () {
    $block = blockWithDraft();

    scheduleDesign('2027-03-10T10:00', '2027-03-10T11:00');

    $this->travelTo(CarbonImmutable::parse('2027-03-10 13:00:00', 'UTC'));
    artisan('theme:publish-scheduled');

    app(SectionRepository::class)->saveDraft($block->id, app()->getLocale(), ['html' => '<p>newer</p>']);
    postJson(route('admin.appearance.sections.publish', $block->theme_code))->assertOk();

    $this->travelTo(CarbonImmutable::parse('2027-03-10 14:00:00', 'UTC'));
    artisan('theme:publish-scheduled');

    expect(publicText($block))->toContain('newer');
});

it('should wait for a draft in progress before bringing back the previous design', function () {
    $block = blockWithDraft();

    scheduleDesign('2027-03-10T10:00', '2027-03-10T11:00');

    $this->travelTo(CarbonImmutable::parse('2027-03-10 13:00:00', 'UTC'));
    artisan('theme:publish-scheduled');

    app(SectionRepository::class)->saveDraft($block->id, app()->getLocale(), ['html' => '<p>unfinished</p>']);

    $this->travelTo(CarbonImmutable::parse('2027-03-10 14:00:00', 'UTC'));
    artisan('theme:publish-scheduled');
    expect(publicText($block))->toContain('campaign');

    postJson(route('admin.appearance.sections.discard', $block->theme_code))->assertOk();
    artisan('theme:publish-scheduled');
    expect(publicText($block))->toContain('usual');
});

it('should refuse a schedule that is past, out of order or has nothing to publish', function () {
    scheduleDesign('2027-03-10T10:00')->assertSessionHasErrors('publish_at');

    blockWithDraft();

    scheduleDesign('2027-03-10T08:59')->assertSessionHasErrors('publish_at');
    scheduleDesign('2027-03-10T10:00', '2027-03-10T09:30')->assertSessionHasErrors('restore_at');

    expect(DesignSchedule::query()->count())->toBe(0);
});

it('should cancel a schedule', function () {
    $block = blockWithDraft();

    scheduleDesign('2027-03-10T10:00');
    delete(route('admin.appearance.sections.cancel_schedule', $block->theme_code))->assertRedirect();

    $this->travelTo(CarbonImmutable::parse('2027-03-10 13:00:00', 'UTC'));
    artisan('theme:publish-scheduled');

    expect(publicText($block))->toContain('usual');
});
