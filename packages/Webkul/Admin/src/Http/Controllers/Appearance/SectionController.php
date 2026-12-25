<?php

namespace Webkul\Admin\Http\Controllers\Appearance;

use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Event;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Webkul\Admin\Http\Controllers\Controller;
use Webkul\CMS\Repositories\PageRepository;
use Webkul\Core\Models\Channel;
use Webkul\Shop\Http\Middleware\PreviewChannel;
use Webkul\Theme\Contracts\Section;
use Webkul\Theme\DesignPublisher;
use Webkul\Theme\Repositories\DesignScheduleRepository;
use Webkul\Theme\Repositories\SectionRepository;
use Webkul\Theme\Sections\SectionType;
use Webkul\Theme\SectionSchema;
use Webkul\Theme\StorefrontTemplates;
use Webkul\Theme\ThemeCatalog;

class SectionController extends Controller
{
    /**
     * Create a new controller instance.
     *
     * @return void
     */
    public function __construct(
        public SectionRepository $sectionRepository,
        protected ThemeCatalog $themeCatalog,
        protected SectionSchema $sectionSchema,
        protected DesignPublisher $designPublisher,
        protected DesignScheduleRepository $designScheduleRepository
    ) {}

    /**
     * Display the section editor for a theme, on a channel that runs it.
     *
     * @return View|RedirectResponse
     */
    public function index(string $code)
    {
        $theme = $this->themeOrFail($code);

        $channel = $this->channelRunning($code);

        if (! $channel) {
            session()->flash('warning', trans('admin::app.appearance.sections.index.inactive-theme'));

            return redirect()->route('admin.appearance.themes.index');
        }

        $locale = $this->requestedLocale($channel);

        return view('admin::appearance.sections.index', [
            'cmsPaths' => app(PageRepository::class)
                ->whereHas('channels', fn ($query) => $query->whereKey($channel->id))
                ->with('translations')
                ->get()
                ->map(fn ($page) => $page->translate($locale->code)?->url_key)
                ->filter()
                ->values(),
            'scopedTheme' => $code,
            'scopedThemeName' => $theme['name'],
            'scopedChannel' => $channel,
            'scopedLocale' => $locale,
            'channels' => core()->getAllChannels(),
            'locales' => $channel->locales,
            'sections' => $this->editableSections($code, $channel->id),
            'hasPreviousDesign' => $this->sectionRepository->hasPreviousDesign($channel->id, $code),
            'schedule' => $this->designScheduleRepository->pending($channel->id, $code),
            'sectionTypes' => $this->sectionSchema->types($code)
                ->map(fn (SectionType $type) => $type->toArray())
                ->values()
                ->all(),
            'previewUrl' => route('shop.appearance.preview', [
                'theme' => $code,
                PreviewChannel::PARAMETER => $channel->code,
                PreviewChannel::LOCALE_PARAMETER => $locale->code,
            ]),
            'publishUrl' => route('admin.appearance.sections.publish', [
                'code' => $code,
                'channel' => $channel->code,
            ]),
            'discardUrl' => route('admin.appearance.sections.discard', [
                'code' => $code,
                'channel' => $channel->code,
            ]),
            'urls' => $this->editorUrls(),
        ]);
    }

    /**
     * Create a section against the theme and channel the editor is scoped to, held back from the
     * storefront until it is published.
     *
     * @return JsonResponse
     */
    public function store(string $code)
    {
        $this->themeOrFail($code);

        $validated = $this->validate(request(), [
            'name' => 'required|max:255',
            'type' => ['required', Rule::in($this->sectionSchema->types($code)->keys()->all())],
        ]);

        $channel = $this->customizableChannel($code);

        $this->guardSingleton($validated['type'], $code, $channel->id);

        Event::dispatch('section.create.before');

        $section = $this->sectionRepository->create($validated + [
            'channel_id' => $channel->id,
            'theme_code' => $code,
            'sort_order' => count($this->editableSections($code, $channel->id)) + 1,
            'status' => 0,
            'draft_status' => true,
        ]);

        Event::dispatch('section.create.after', $section);

        $sections = $this->editableSections($code, $channel->id);

        $this->sectionRepository->reorder(array_column($sections, 'id'));

        return new JsonResponse([
            'section' => $this->sectionRow($section->refresh()),
            'message' => trans('admin::app.appearance.sections.create-success'),
        ]);
    }

    /**
     * Update the specified section.
     *
     * @return RedirectResponse
     */
    public function update(int $id)
    {
        $this->validate(request(), [
            'name' => 'required|max:255',
            'sort_order' => 'required|numeric',
            'type' => ['required', Rule::in($this->sectionSchema->types(request('theme_code'))->keys()->all())],
            'channel_id' => 'required|in:'.implode(',', (core()->getAllChannels()->pluck('id')->toArray())),
            'theme_code' => 'required',
        ]);

        $section = $this->sectionOrFail($id);

        abort_unless(
            $this->themeCatalog->isActive((string) request('theme_code'), (int) request('channel_id')),
            $this->inactiveThemeResponse()
        );

        if ($this->changesTypeOrChannel($section)) {
            $this->guardSingleton(
                request('type'),
                request('theme_code'),
                (int) request('channel_id'),
                $id
            );
        }

        $locale = request('locale');

        $data = request()->only(
            'locale',
            'type',
            'name',
            'sort_order',
            'channel_id',
            'theme_code',
            'status',
            $locale
        );

        Event::dispatch('section.update.before', $id);

        $data['status'] = request()->input('status') == 'on';

        $section = $this->sectionRepository->update($data, $id);

        Event::dispatch('section.update.after', $section);

        session()->flash('success', trans('admin::app.appearance.sections.update-success'));

        return redirect()->route('admin.appearance.sections.index', ['code' => $section->theme_code]);
    }

    /**
     * Delete the specified section.
     *
     * @return JsonResponse
     */
    public function destroy(int $id)
    {
        $this->sectionOrFail($id);

        Event::dispatch('section.draft.save.before', $id);

        $section = $this->sectionRepository->stageRemoval($id);

        Event::dispatch('section.draft.save.after', $section);

        return new JsonResponse([
            'section' => $this->sectionRow($section),
            'message' => trans('admin::app.appearance.sections.update-success'),
        ], 200);
    }

    /**
     * The field schema for a section together with the values the editor should show, which are
     * its draft when one is pending and its published options otherwise.
     */
    public function fields(int $id): JsonResponse
    {
        $section = $this->sectionOrFail($id);

        $translation = $section->translate(core()->getRequestedLocaleCode());

        $type = $section->getTypeInstance();

        $options = $translation?->draft_options ?? $translation?->options ?? [];

        return new JsonResponse([
            'schema' => $type?->getEditorFields($section) ?? [],
            'options' => ($type?->prepareForEditor($options) ?? $options) ?: (object) [],
        ]);
    }

    /**
     * Store unpublished edits for a section, so the preview can render them.
     */
    public function saveDraft(int $id): JsonResponse
    {
        $this->validate(request(), [
            'options' => 'required|array',
        ]);

        $this->sectionOrFail($id);

        Event::dispatch('section.draft.save.before', $id);

        $section = $this->sectionRepository->saveDraft(
            $id,
            core()->getRequestedLocaleCode(),
            request()->input('options')
        );

        Event::dispatch('section.draft.save.after', $section);

        return new JsonResponse([
            'has_draft' => $this->sectionRepository->hasDraft($section),
        ]);
    }

    /**
     * Store one uploaded file for a section, returning the path to record and the reference
     * to write into markup.
     */
    public function uploadMedia(int $id): JsonResponse
    {
        $section = $this->sectionOrFail($id);

        $video = $section->type === 'native_layout' && request()->input('kind') === 'video';
        $font = request()->input('kind') === 'font';
        abort_if($font && $section->type !== 'brand', 422);

        $this->validate(request(), [
            'file' => match (true) {
                $video => 'required|file|mimes:mp4,webm|max:51200',
                $font => 'required|file|max:2048|mimetypes:font/woff,font/woff2,application/font-woff,application/font-woff2,application/x-font-woff',
                in_array($section->type, ['brand', 'hero', 'native_layout'], true) => 'required|mimes:bmp,jpeg,jpg,png,webp|max:10240|dimensions:max_width=6000,max_height=6000',
                default => 'required|mimes:bmp,jpeg,jpg,png,webp,mp4,webm,ogg|max:51200',
            },
        ]);

        Event::dispatch('section.media.upload.before', $id);

        $media = $font
            ? $this->sectionRepository->storeFont($id, request()->file('file'))
            : $this->sectionRepository->storeMedia($id, request()->file('file'));

        Event::dispatch('section.media.upload.after', $media);

        return new JsonResponse(array_merge($media, [
            'ref' => bagisto_theme_storage()->mediaReference($media['path']),
        ]));
    }

    /**
     * Publish every pending edit of a theme's channel to the storefront, as a whole set because
     * ordering is relative across the sections.
     */
    public function publish(string $code): JsonResponse
    {
        $this->themeOrFail($code);

        $channel = $this->customizableChannel($code);

        $published = $this->designPublisher->publish($channel, $code);

        return new JsonResponse([
            'published' => $published->count(),
            'sections' => $this->editableSections($code, $channel->id),
            'message' => trans('admin::app.appearance.sections.update-success'),
        ]);
    }

    /**
     * Stage a built-in layout or an empty home page for the selected channel.
     */
    public function applyTemplate(string $code, StorefrontTemplates $templates): RedirectResponse
    {
        $this->themeOrFail($code);
        $channel = $this->customizableChannel($code);
        $validated = request()->validate([
            'template' => ['required', Rule::in(['blank', ...array_keys($templates->catalog($code))])],
            'confirmed' => ['exclude_unless:template,blank', 'required', 'accepted'],
        ]);

        $scope = [
            'code' => $code,
            'channel' => $channel->code,
            'locale' => $this->requestedLocale($channel)->code,
        ];

        Event::dispatch('section.template.apply.before', [$channel, $validated['template']]);

        $sections = $this->sectionRepository->stageTemplate(
            $channel->id,
            $code,
            $validated['template'] === 'blank' ? null : $validated['template'],
            $channel->locales->pluck('code')->push($this->requestedLocale($channel)->code)->unique(),
            $channel->name,
        );

        Event::dispatch('section.template.apply.after', [$channel, $sections]);

        return redirect()->route('admin.appearance.sections.index', $scope)
            ->with('success', trans($validated['template'] === 'blank'
                ? 'admin::storefront.start-blank'
                : 'admin::storefront.applied'));
    }

    /**
     * Recover the last public snapshot of the selected design.
     */
    public function restore(string $code): RedirectResponse
    {
        $this->themeOrFail($code);
        $channel = $this->customizableChannel($code);

        request()->validate(['confirmed' => 'accepted']);

        $this->designPublisher->restore($channel, $code);

        return redirect()->route('admin.appearance.sections.index', [
            'code' => $code,
            'channel' => $channel->code,
            'locale' => $this->requestedLocale($channel)->code,
        ])->with('success', trans('admin::storefront.restored'));
    }

    /**
     * Set when the draft of a channel's design goes public and, if asked, when the current one returns.
     * The dates are read in the channel's time zone.
     */
    public function schedule(string $code): RedirectResponse
    {
        $this->themeOrFail($code);

        $channel = $this->customizableChannel($code);

        $validated = request()->validate([
            'publish_at' => 'required|date_format:Y-m-d\TH:i',
            'restore_at' => 'nullable|date_format:Y-m-d\TH:i|after:publish_at',
        ]);

        [$publishAt, $restoreAt] = array_map(
            fn (?string $date) => $date ? CarbonImmutable::parse($date, $channel->timezone ?: config('app.timezone'))->setTimezone(config('app.timezone')) : null,
            [$validated['publish_at'], $validated['restore_at'] ?? null],
        );

        if (
            $publishAt->isPast()
            || $this->sectionRepository->draftedSections($channel->id, $code)->isEmpty()
        ) {
            throw ValidationException::withMessages(['publish_at' => trans('admin::storefront.schedule-invalid')]);
        }

        $this->designScheduleRepository->updateOrCreate(
            ['channel_id' => $channel->id, 'theme_code' => $code],
            ['publish_at' => $publishAt, 'restore_at' => $restoreAt],
        );

        return back()->with('success', trans('admin::storefront.schedule-saved'));
    }

    /**
     * Cancel the scheduled change of a channel's design.
     */
    public function cancelSchedule(string $code): RedirectResponse
    {
        $this->themeOrFail($code);

        $this->designScheduleRepository->cancel($this->customizableChannel($code)->id, $code);

        return back()->with('success', trans('admin::storefront.schedule-cancelled'));
    }

    /**
     * Throw away every pending edit of a theme's channel.
     */
    public function discard(string $code): JsonResponse
    {
        $this->themeOrFail($code);

        $channel = $this->customizableChannel($code);

        $drafted = $this->sectionRepository->draftedSections($channel->id, $code);

        $drafted->each(fn ($section) => Event::dispatch('section.draft.discard.before', $section->id));

        $discarded = $this->sectionRepository->discardDrafts($drafted);

        $discarded->each(fn ($section) => Event::dispatch('section.draft.discard.after', $section));

        return new JsonResponse([
            'discarded' => $discarded->count(),
            'sections' => $this->editableSections($code, $channel->id),
            'message' => trans('admin::app.appearance.sections.index.discarded'),
        ]);
    }

    /**
     * Turn a section on or off.
     */
    public function status(int $id): JsonResponse
    {
        $this->sectionOrFail($id);

        Event::dispatch('section.draft.save.before', $id);

        $section = $this->sectionRepository->saveStatusDraft($id, request()->boolean('status'));

        Event::dispatch('section.draft.save.after', $section);

        return new JsonResponse([
            'status' => request()->boolean('status'),
            'has_draft' => $this->sectionRepository->hasDraft($section),
        ]);
    }

    /**
     * Copy a section, so a similar one does not have to be rebuilt by hand.
     */
    public function duplicate(int $id): JsonResponse
    {
        $section = $this->sectionOrFail($id);

        $this->guardSingleton($section->type, $section->theme_code, $section->channel_id);

        Event::dispatch('section.create.before');

        $section = $this->sectionRepository->duplicate($id);

        Event::dispatch('section.create.after', $section);

        return new JsonResponse([
            'section' => $this->sectionRow($section),
            'message' => trans('admin::app.appearance.sections.create-success'),
        ]);
    }

    /**
     * Apply a new order after the list has been dragged.
     */
    public function reorder(): JsonResponse
    {
        $this->validate(request(), [
            'sections' => 'required|array|min:1',
            'sections.*' => 'required|integer|distinct',
        ]);

        $sections = $this->sectionRepository->findWhereIn('id', request()->input('sections'));

        abort_if(
            $sections->count() !== count(request()->input('sections'))
            || $sections->pluck('channel_id')->unique()->count() !== 1
            || $sections->pluck('theme_code')->unique()->count() !== 1,
            422,
        );

        abort_if(
            $sections->contains(fn ($section) => ! $this->isCustomizable($section)),
            $this->inactiveThemeResponse()
        );

        $sectionIds = $this->withPinnedLast(request()->input('sections'), $sections);

        Event::dispatch('section.reorder.before', $sectionIds);

        $this->sectionRepository->saveOrderDraft($sectionIds);

        $sections = $this->sectionRepository->findWhereIn('id', $sectionIds);

        Event::dispatch('section.reorder.after', $sections);

        return new JsonResponse([
            'pending' => $sections->mapWithKeys(fn ($section) => [
                $section->id => $this->sectionRepository->hasDraft($section),
            ]),
        ]);
    }

    /**
     * Endpoints the editor calls, with `__ID__` standing in for the section.
     */
    protected function editorUrls(): array
    {
        return [
            'duplicate' => route('admin.appearance.sections.duplicate', ['id' => '__ID__']),
            'status' => route('admin.appearance.sections.status', ['id' => '__ID__']),
            'fields' => route('admin.appearance.sections.fields', ['id' => '__ID__']),
            'draft' => route('admin.appearance.sections.draft', ['id' => '__ID__']),
            'media' => route('admin.appearance.sections.media', ['id' => '__ID__']),
            'media_base' => bagisto_theme_storage()->base(),
            'delete' => route('admin.appearance.sections.delete', ['id' => '__ID__']),
        ];
    }

    /**
     * The channel a request names, falling back to the default channel.
     *
     * @return Channel
     */
    protected function requestedChannel()
    {
        $channel = core()->getAllChannels()->firstWhere('code', request('channel'));

        return $channel ?? core()->getDefaultChannel();
    }

    /**
     * The requested channel when it runs the theme, else the one the panel is opened on, else the first that does.
     *
     * @return Channel|null
     */
    protected function channelRunning(string $code)
    {
        $channels = $this->themeCatalog->activeChannels($code);

        return $channels->firstWhere('code', request('channel'))
            ?? $channels->firstWhere('code', core()->getCurrentChannelCode())
            ?? $channels->first();
    }

    /**
     * The requested channel, refused unless it currently runs the theme.
     *
     * @return Channel
     */
    protected function customizableChannel(string $code)
    {
        $channel = $this->requestedChannel();

        abort_unless($this->themeCatalog->isActive($code, $channel->id), $this->inactiveThemeResponse());

        return $channel;
    }

    /**
     * The locale being edited, which has to be one the channel actually runs.
     *
     * @param  Channel  $channel
     */
    protected function requestedLocale($channel)
    {
        $locales = $channel->locales;

        return $locales->firstWhere('code', request('locale'))
            ?? $locales->firstWhere('code', app()->getLocale())
            ?? $locales->first()
            ?? core()->getCurrentLocale();
    }

    /**
     * The section being acted on, as a 404 once it is gone or a 403 when its theme is inactive.
     */
    protected function sectionOrFail(int $id): Section
    {
        $section = $this->sectionRepository->find($id);

        abort_unless($section, new JsonResponse([
            'message' => trans('admin::app.appearance.sections.index.gone'),
        ], 404));

        abort_unless($this->isCustomizable($section), $this->inactiveThemeResponse());

        return $section;
    }

    /**
     * Whether a section belongs to the theme its channel currently runs.
     *
     * @param  Section  $section
     */
    protected function isCustomizable($section): bool
    {
        return $section->removal !== 'published'
            && $this->themeCatalog->isActive((string) $section->theme_code, (int) $section->channel_id);
    }

    /**
     * The answer given when a theme that is not active is asked to be customized.
     */
    protected function inactiveThemeResponse(): JsonResponse
    {
        return new JsonResponse([
            'message' => trans('admin::app.appearance.sections.index.inactive-theme'),
        ], 403);
    }

    /**
     * The requested theme from the catalog, or a 404 when this installation does not have it.
     */
    protected function themeOrFail(string $code): array
    {
        abort_unless($this->themeCatalog->isInstalled($code), 404);

        return $this->themeCatalog->find($code);
    }

    /**
     * Sections of a theme, in render order with the pinned ones last, shaped for the editor list.
     */
    protected function editableSections(string $themeCode, int $channelId): array
    {
        return $this->sectionRepository
            ->orderBy('sort_order')
            ->findWhere([
                'channel_id' => $channelId,
                'theme_code' => $themeCode,
            ])
            ->reject(fn ($section) => $section->removal === 'published')
            ->sortBy([
                fn ($first, $second) => $this->isPinned($first) <=> $this->isPinned($second),
                fn ($first, $second) => ($first->draft_sort_order ?? $first->sort_order) <=> ($second->draft_sort_order ?? $second->sort_order),
                'id',
            ])
            ->map(fn ($section) => $this->sectionRow($section))
            ->values()
            ->toArray();
    }

    /**
     * The given order with the pinned sections moved to the end, so a reorder cannot lift them.
     */
    protected function withPinnedLast(array $sectionIds, $sections): array
    {
        $pinned = $sections
            ->filter(fn ($section) => $this->isPinned($section))
            ->pluck('id')
            ->all();

        $free = array_values(array_diff($sectionIds, $pinned));

        return array_merge($free, array_values(array_intersect($sectionIds, $pinned)));
    }

    /**
     * Whether an update moves a section to another type or channel, which is when a singleton type is guarded.
     *
     * @param  Section  $section
     */
    protected function changesTypeOrChannel($section): bool
    {
        return $section->type !== request('type')
            || (int) $section->channel_id !== (int) request('channel_id');
    }

    /**
     * Refuse a second section of a type a channel may hold only one of, however it is reached.
     */
    protected function guardSingleton(?string $type, ?string $themeCode, int $channelId, ?int $ignoreId = null): void
    {
        $sectionType = $this->sectionSchema->type($themeCode, $type);

        if (! $sectionType?->isSingleton()) {
            return;
        }

        $existing = $this->sectionRepository
            ->findWhere([
                'type' => $type,
                'theme_code' => $themeCode,
                'channel_id' => $channelId,
            ])
            ->filter(fn ($section) => $section->id !== $ignoreId && $section->removal !== 'published');

        if ($existing->isEmpty()) {
            return;
        }

        throw ValidationException::withMessages([
            'type' => trans('admin::app.appearance.sections.create.singleton-exists', [
                'type' => $sectionType->getTitle(),
            ]),
        ]);
    }

    /**
     * Whether a section is fixed to the bottom of the page.
     *
     * @param  Section  $section
     */
    protected function isPinned($section): bool
    {
        return (bool) $section->getTypeInstance()?->isPinned();
    }

    /**
     * One section, shaped for the editor list.
     *
     * @param  Section  $section
     */
    protected function sectionRow($section): array
    {
        return [
            'id' => $section->id,
            'name' => $section->name,
            'type' => $section->type,
            'status' => $section->removal !== 'pending' && (bool) ($section->draft_status ?? $section->status),
            'pending_removal' => $section->removal === 'pending',
            'has_draft' => $this->sectionRepository->hasDraft($section),
            'is_pinned' => $this->isPinned($section),
        ];
    }
}
