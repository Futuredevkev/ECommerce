<?php

namespace Webkul\Theme\Repositories;

use DateTimeInterface;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;
use Webkul\Core\Eloquent\Repository;
use Webkul\Theme\Contracts\Section;
use Webkul\Theme\Enums\SectionTypeEnum;
use Webkul\Theme\SectionPlacement;
use Webkul\Theme\Sections\NativeLayout;
use Webkul\Theme\SectionSchema;
use Webkul\Theme\StorefrontTemplates;
use Webkul\Theme\Studio;
use Webkul\Theme\TemplatePhoto;

class SectionRepository extends Repository
{
    /**
     * Set on the request's internal attribute bag while the appearance preview renders, so a
     * visitor cannot ask a storefront page for unpublished drafts.
     */
    public const PREVIEWING = 'appearance_previewing';

    /**
     * The transient sections shown during a protected template preview.
     */
    public const TEMPLATE_PREVIEW = 'appearance_template_preview';

    /**
     * How long a draft save leaves an upload it does not name, since the draft that names it
     * can reach the server after an earlier one the editor queued before the upload finished.
     */
    public const UNSAVED_UPLOAD_GRACE_MINUTES = 5;

    /**
     * Specify model class name.
     */
    public function model(): string
    {
        return Section::class;
    }

    /**
     * Initialize a built-in theme once, keeping previous customizations on subsequent activations.
     */
    public function initializeDesign(int $channelId, string $code, iterable $locales, string $name, string $mode): void
    {
        if (! isset(StorefrontTemplates::DESIGNS[$code])) {
            return;
        }

        DB::transaction(function () use ($channelId, $code, $locales, $name, $mode) {
            if ($this->lockedSections($channelId, $code)->isNotEmpty()) {
                return;
            }

            $initial = $this->stageTemplate($channelId, $code, $code, $locales, $name, $mode);
            $this->publishDrafts($initial);
        }, 3);
    }

    /**
     * Stage a storefront template or an empty home page while retaining the public layout.
     */
    public function stageTemplate(int $channelId, string $theme, ?string $template, iterable $locales, string $storeName, string $mode = 'photos'): Collection
    {
        return DB::transaction(function () use ($channelId, $theme, $template, $locales, $storeName, $mode) {
            $sections = $this->lockedSections($channelId, $theme);

            $this->requireCleanDraft($sections);

            $removed = $sections->filter(fn ($section) => $section->removal !== 'published'
                && ($this->isHomeSection($section) || (
                    $template !== null
                    && $section->template_managed
                    && ! $section->getTypeInstance()?->rendersInLayout()
                )));

            foreach ($removed as $section) {
                $section->removal = 'pending';
                $section->save();
            }

            if ($template === null) {
                return $removed;
            }

            $created = collect();
            $position = (int) $sections->max('sort_order');
            $shared = $sections->reject(fn ($section) => $section->removal === 'published')
                ->whereIn('type', ['brand', 'native_layout'])
                ->keyBy('type');

            $photos = [];

            foreach ($locales as $locale) {
                foreach (app(StorefrontTemplates::class)->sections($template, $locale, $storeName) as $index => $block) {
                    if ($mode === 'empty' && ! in_array($block['type'], ['brand', 'native_layout'], true)) {
                        continue;
                    }

                    if ($block['type'] === 'hero' && $mode === 'catalog') {
                        $block['options']['design'] = '';
                    }

                    if ($mode !== 'photos' && $block['type'] === SectionTypeEnum::IMAGE_CAROUSEL->value) {
                        continue;
                    }

                    $section = $created->get($index) ?? $shared->get($block['type']);

                    if (! $section) {
                        $section = $this->create([
                            'channel_id' => $channelId,
                            'theme_code' => $theme,
                            'type' => $block['type'],
                            'name' => $block['name'],
                            'status' => false,
                            'draft_status' => true,
                            'sort_order' => ++$position,
                        ]);

                        $section->template_managed = true;
                    }

                    if ($block['type'] === 'hero' && $mode === 'photos') {
                        $block['options']['image'] = $photos[$index] ??= TemplatePhoto::install($this->mediaDirectory($section), $template);
                    }

                    if ($block['type'] === SectionTypeEnum::IMAGE_CAROUSEL->value) {
                        foreach ($block['options']['images'] as $positionKey => $slide) {
                            $block['options']['images'][$positionKey]['image'] = $photos[$index][$positionKey] ??= TemplatePhoto::install($this->mediaDirectory($section), $slide['sample']);
                            unset($block['options']['images'][$positionKey]['sample']);
                        }
                    }

                    $created->put($index, $section);
                    $translation = $section->translateOrNew($locale);
                    $translation->draft_options = $this->sanitizeOptions(
                        $block['type'],
                        $block['options'] + ($translation->options ?? []),
                        $theme,
                    );
                    $section->draft_status = $section->status ? null : true;
                    $section->save();
                }
            }

            return $created;
        }, 3);
    }

    /**
     * Build transient sections for the protected template preview.
     */
    public function previewTemplate(string $theme, string $template, string $locale, string $storeName): Collection
    {
        return collect(app(StorefrontTemplates::class)->sections($template, $locale, $storeName))
            ->map(function (array $block) use ($theme, $locale) {
                $section = $this->model->newInstance([
                    'theme_code' => $theme,
                    'name' => $block['name'],
                    'type' => $block['type'],
                ]);

                $section->translateOrNew($locale)->options = $this->sanitizeOptions($block['type'], $block['options'], $theme);

                return $section;
            });
    }

    /**
     * Promote the latest drafts and retain the immediately preceding publication.
     */
    public function publishDesign(int $channelId, string $theme): Collection
    {
        [$published, $retired] = DB::transaction(function () use ($channelId, $theme) {
            $sections = $this->lockedSections($channelId, $theme);
            $drafts = $sections->filter(fn ($section) => $this->hasDraft($section));

            if ($drafts->isEmpty()) {
                return [$drafts, collect()];
            }

            $retired = $sections->whereNotNull('previous_publication');

            foreach ($sections as $section) {
                $section->previous_publication = $drafts->has($section->id) ? $this->publicationOf($section) : null;
                $section->save();
            }

            return [$drafts->map(fn ($section) => $this->publishDraft($section->id, false)), $retired];
        }, 3);

        $published->union($retired)->each(fn ($section) => $this->purgeUnreferencedMedia($section));

        $this->dropRemovedSections($channelId, $theme);

        return $published;
    }

    /**
     * Delete the sections removed before the previous publication, which nothing can bring back.
     */
    protected function dropRemovedSections(int $channelId, string $theme): void
    {
        $this->model->where('channel_id', $channelId)
            ->where('theme_code', $theme)
            ->where('removal', 'published')
            ->whereNull('previous_publication')
            ->get()
            ->reject(fn ($section) => $this->hasDraft($section))
            ->each(function ($section) {
                $this->purgeUnreferencedMedia($section);

                $section->delete();
            });
    }

    /**
     * Swap the public design with the previous one for this theme and channel.
     */
    public function restoreDesign(int $channelId, string $theme): Collection
    {
        return DB::transaction(function () use ($channelId, $theme) {
            $sections = $this->lockedSections($channelId, $theme);

            $this->requireCleanDraft($sections);

            return $sections->whereNotNull('previous_publication')->map(function ($section) {
                $previous = $section->previous_publication;
                $section->previous_publication = $this->publicationOf($section);
                $section->status = $previous['status'];
                $section->sort_order = $previous['sort_order'];
                $section->removal = $previous['removal'] ?? null;

                foreach ($section->translations as $translation) {
                    $translation->options = $previous['options'][$translation->locale] ?? null;
                }

                $section->save();

                return $section;
            })->values();
        }, 3);
    }

    /**
     * Whether this design has a publication that can be restored.
     */
    public function hasPreviousDesign(int $channelId, string $theme): bool
    {
        return $this->model->where('channel_id', $channelId)
            ->where('theme_code', $theme)
            ->whereNotNull('previous_publication')
            ->exists();
    }

    /**
     * Update the specified section.
     *
     * @param  array  $data
     * @param  int  $id
     */
    public function update($data, $id): Section
    {
        $locale = core()->getRequestedLocaleCode();

        $withUploads = in_array($data['type'], [
            SectionTypeEnum::IMAGE_CAROUSEL->value,
            SectionTypeEnum::SERVICES_CONTENT->value,
        ]);

        if (
            ! $withUploads
            && is_array($data[$locale]['options'] ?? null)
        ) {
            $data[$locale]['options'] = $this->sanitizeOptions(
                $data['type'],
                $data[$locale]['options'] ?? [],
                $data['theme_code'] ?? null
            );
        }

        if ($withUploads) {
            unset($data[$locale]['options']);
        }

        $section = parent::update($data, $id);

        if ($withUploads) {
            $this->uploadImage(request()->all(), $section);
        }

        $this->purgeUnreferencedMedia($section);

        return $section;
    }

    /**
     * Mass update the status of the given sections, returning how many were updated.
     *
     * @return int
     */
    public function massUpdateStatus(array $data, array $sectionIds)
    {
        return $this->model->whereIn('id', $sectionIds)->update($data);
    }

    /**
     * Upload the images posted with the legacy section form.
     *
     * @return void|string
     */
    public function uploadImage(array $data, Section $section)
    {
        $locale = core()->getRequestedLocaleCode();

        if (isset($data[$locale]['deleted_sliders'])) {
            foreach ($data[$locale]['deleted_sliders'] as $slider) {
                Storage::delete(bagisto_theme_storage()->normalize($slider['image']));
            }
        }

        if (! isset($data[$locale]['options'])) {
            return;
        }

        $options = [];

        foreach ($data[$locale]['options'] as $image) {
            if (isset($image['service_icon'])) {
                $options['services'][] = [
                    'service_icon' => $image['service_icon'],
                    'description' => $image['description'],
                    'title' => $image['title'],
                ];
            } elseif ($image['image'] instanceof UploadedFile) {
                try {
                    $path = $this->mediaDirectory($section).'/'.Str::random(40).'.webp';

                    $encoded = image_manager()->fromUpload($image['image'])->toWebp()->toBytes();

                    Storage::put($path, (string) $encoded);
                } catch (\Exception $e) {
                    session()->flash('error', $e->getMessage());

                    return redirect()->back();
                }

                $options['images'][] = [
                    'image' => $path,
                    'link' => $image['link'],
                    'title' => $image['title'],
                ];
            } else {
                $options['images'][] = $image;
            }
        }

        $translatedModel = $section->translate($locale);
        $translatedModel->options = $this->sanitizeOptions($section->type, $options, $section->theme_code);
        $translatedModel->section_id = $section->id;
        $translatedModel->save();
    }

    /**
     * Store unpublished edits for a section in the given locale, shaped the way the storefront reads them.
     *
     * @param  int  $id
     */
    public function saveDraft($id, string $locale, array $options): Section
    {
        $section = DB::transaction(function () use ($id, $locale, $options) {
            $section = $this->model->newQuery()->lockForUpdate()->findOrFail($id);
            abort_if($section->removal === 'published', 404);

            $options = $section->getTypeInstance()?->prepareForStorage($options) ?? $options;
            $options = $this->scopeStructuredImages($section, $options);
            $section->translateOrNew($locale)->draft_options = $this->sanitizeOptions($section->type, $options, $section->theme_code);
            $section->save();

            return $section;
        }, 3);

        $this->purgeUnreferencedMedia($section, now()->subMinutes(self::UNSAVED_UPLOAD_GRACE_MINUTES));

        return $section;
    }

    /**
     * Hold a section's new on or off state, until it is published.
     *
     * @param  int  $id
     */
    public function saveStatusDraft($id, bool $status): Section
    {
        $section = $this->findOrFail($id);

        $section->draft_status = $status === (bool) $section->status ? null : $status;

        $section->save();

        return $section->refresh();
    }

    /**
     * Hold a new order for the given sections, until it is published.
     */
    public function saveOrderDraft(array $sectionIds): void
    {
        $sections = $this->findWhereIn('id', $sectionIds)->keyBy('id');

        $this->closeOrderGaps($sections);

        foreach (array_values($sectionIds) as $position => $id) {
            $section = $sections->get($id);

            if (! $section) {
                continue;
            }

            $order = $position + 1;

            $section->draft_sort_order = $order === (int) $section->sort_order ? null : $order;

            $section->save();
        }
    }

    /**
     * Whether a section is holding any change the storefront has not been given yet.
     *
     * @param  Section  $section
     */
    public function hasDraft($section): bool
    {
        return $section->removal === 'pending'
            || ! is_null($section->draft_status)
            || ! is_null($section->draft_sort_order)
            || $section->translations->contains(fn ($translation) => ! is_null($translation->draft_options));
    }

    /**
     * Hide a section in the preview until the merchant publishes the draft.
     */
    public function stageRemoval(int $id): Section
    {
        $section = $this->findOrFail($id);
        $section->removal = 'pending';
        $section->save();

        return $section;
    }

    /**
     * Promote every pending draft of a section, in every locale, to what the storefront renders.
     *
     * @param  int  $id
     */
    public function publishDraft($id, bool $cleanMedia = true): Section
    {
        $section = $this->findOrFail($id);

        foreach ($section->translations as $translation) {
            if (is_null($translation->draft_options)) {
                continue;
            }

            $translation->options = $this->sanitizeOptions($section->type, $translation->draft_options, $section->theme_code);

            $translation->draft_options = null;

            $translation->save();
        }

        if (! is_null($section->draft_status)) {
            $section->status = $section->draft_status;
        }

        if (! is_null($section->draft_sort_order)) {
            $section->sort_order = $section->draft_sort_order;
        }

        if ($section->removal === 'pending') {
            $section->status = false;
            $section->removal = 'published';

            foreach ($section->translations as $translation) {
                $translation->options = null;
                $translation->save();
            }
        }

        $section->draft_status = null;

        $section->draft_sort_order = null;

        $section->save();

        if ($cleanMedia) {
            $this->purgeUnreferencedMedia($section);
        }

        return $section->refresh();
    }

    /**
     * Throw away every pending draft of a section.
     *
     * @param  int  $id
     */
    public function discardDraft($id): Section
    {
        $section = $this->findOrFail($id);

        foreach ($section->translations as $translation) {
            if (is_null($translation->draft_options)) {
                continue;
            }

            $translation->draft_options = null;

            $translation->save();
        }

        $section->removal = $section->removal === 'pending' ? null : $section->removal;
        if ($this->isUnpublishedTemplateSection($section)) {
            $section->removal = 'published';
        }
        $section->draft_status = null;

        $section->draft_sort_order = null;

        $section->save();

        $this->purgeUnreferencedMedia($section);

        return $section->refresh();
    }

    /**
     * The sections of a theme's channel that are holding a change.
     */
    public function draftedSections(int $channelId, string $themeCode): Collection
    {
        return $this->findWhere([
            'channel_id' => $channelId,
            'theme_code' => $themeCode,
        ])->filter(fn ($section) => $this->hasDraft($section))->values();
    }

    /**
     * Promote the given sections' pending drafts in one transaction, since ordering is relative
     * across the whole set.
     *
     * @return Collection The sections as they now stand.
     */
    public function publishDrafts(Collection $sections): Collection
    {
        return $this->runOnDrafted($sections, fn ($section) => $this->publishDraft($section->id));
    }

    /**
     * Throw away the given sections' pending drafts in one transaction.
     *
     * @return Collection The sections as they now stand.
     */
    public function discardDrafts(Collection $sections): Collection
    {
        return $this->runOnDrafted($sections, fn ($section) => $this->discardDraft($section->id));
    }

    /**
     * Whether the page being rendered is the appearance preview.
     */
    public function isPreviewing(): bool
    {
        return (bool) request()->attributes->get(self::PREVIEWING, false);
    }

    /**
     * Every section a channel shows on its home page, in render order.
     */
    public function getRenderable(int $channelId, string $themeCode)
    {
        return $this->live([
            'channel_id' => $channelId,
            'theme_code' => $themeCode,
        ]);
    }

    /**
     * Every section of a type a channel shows, in render order and drafted when previewing.
     */
    public function findAllOfType(string $type, int $channelId, string $themeCode, string $locale)
    {
        $criteria = [
            'type' => $type,
            'theme_code' => $themeCode,
            'channel_id' => $channelId,
        ];

        return $this->isPreviewing()
            ? $this->drafted($criteria, $locale)
            : $this->live($criteria);
    }

    /**
     * The single section of a type a channel shows, drafted when previewing, for the types the
     * layout draws rather than the home page.
     */
    public function findOneOfType(string $type, int $channelId, string $themeCode, string $locale)
    {
        return $this->findAllOfType($type, $channelId, $themeCode, $locale)->first();
    }

    /**
     * Read a published section regardless of the current request preview context.
     */
    public function findPublishedOfType(string $type, int $channelId, string $themeCode): ?Section
    {
        return $this->live([
            'type' => $type,
            'channel_id' => $channelId,
            'theme_code' => $themeCode,
        ])->first();
    }

    /**
     * Resolve the reusable blocks for the stock layout's named page areas.
     */
    public function pageBlocks(int $channelId, string $theme, string $locale, string $path): Collection
    {
        $criteria = [
            'channel_id' => $channelId,
            'theme_code' => $theme,
            ['type', 'in', SectionPlacement::TYPES],
        ];

        $sections = $this->isPreviewing() ? $this->drafted($criteria, $locale) : $this->live($criteria);

        if ($template = request()->attributes->get(self::TEMPLATE_PREVIEW)) {
            $sections = $sections->reject(fn ($section) => $section->template_managed)
                ->concat($template->whereIn('type', SectionPlacement::TYPES));
        }

        return $sections
            ->filter(function ($section) use ($path) {
                $options = $section->options ?? [];
                $target = $options['page_path'] ?? '';

                return ($options['placement'] ?? 'home') !== 'home'
                    && ($target === '' || $target === $path);
            })
            ->groupBy(fn ($section) => $section->options['placement']);
    }

    /**
     * Sections a channel renders, each resolved to its draft where one exists, for the preview.
     *
     * @return Collection
     */
    public function getDraftedForPreview(int $channelId, string $themeCode, string $locale)
    {
        return $this->drafted([
            'channel_id' => $channelId,
            'theme_code' => $themeCode,
        ], $locale);
    }

    /**
     * Copy a section with its translated options, directly below the original.
     *
     * @param  int  $id
     */
    public function duplicate($id): Section
    {
        $target = null;

        try {
            return DB::transaction(function () use ($id, &$target) {
                $section = $this->findOrFail($id);
                $this->makeRoomBelow($section);

                $copy = $section->replicateWithTranslations();
                $copy->name = mb_substr($section->name.' '.trans('admin::app.appearance.sections.index.copy-suffix'), 0, 255);
                $copy->sort_order = $section->sort_order + 1;
                $copy->status = false;
                $copy->draft_status = true;
                $copy->draft_sort_order = null;
                $copy->previous_publication = null;
                $copy->removal = null;
                $copy->save();

                $target = $this->mediaDirectory($copy);
                $this->copyMedia($section, $copy, $target);

                return $copy;
            });
        } catch (Throwable $exception) {
            if ($target) {
                Storage::deleteDirectory($target);
            }

            throw $exception;
        }
    }

    /**
     * Apply a new order to a set of sections, written through the parent because this
     * repository's `update()` expects a whole section payload.
     */
    public function reorder(array $sectionIds): void
    {
        foreach (array_values($sectionIds) as $position => $sectionId) {
            parent::update(['sort_order' => $position + 1], $sectionId);
        }
    }

    /**
     * Store a single uploaded image against a section, returning the path on the disk, which the
     * storefront resolves to a url when it renders so the row survives a change of disk or domain.
     *
     * @param  int  $id
     */
    public function storeImage($id, UploadedFile $file): string
    {
        $section = $this->findOrFail($id);

        $path = $this->mediaDirectory($section).'/'.Str::random(40).'.webp';

        Storage::put($path, image_manager()->fromUpload($file)->toWebp()->toBytes());

        return $path;
    }

    /**
     * Store an uploaded image as webp, or a video as it was uploaded, against a section.
     *
     * @param  int  $id
     * @return array{path: string, type: string}
     */
    public function storeMedia($id, UploadedFile $file): array
    {
        $section = $this->findOrFail($id);

        if (! Str::startsWith((string) $file->getMimeType(), 'video/')) {
            return [
                'path' => $this->storeImage($section->id, $file),
                'type' => 'image',
            ];
        }

        $path = Storage::putFileAs(
            $this->mediaDirectory($section),
            $file,
            Str::random(40).'.'.$file->extension()
        );

        return [
            'path' => $path,
            'type' => 'video',
        ];
    }

    /**
     * Store a bounded web font with a verified container header and a generated path.
     */
    public function storeFont(int $id, UploadedFile $file): array
    {
        $section = $this->findOrFail($id);
        $header = file_get_contents($file->getPathname(), length: 48);
        $type = substr($header ?: '', 0, 4);
        $extension = match ($type) {
            'wOFF' => 'woff',
            'wOF2' => 'woff2',
            default => null,
        };
        $length = $header && strlen($header) >= 48 ? unpack('N', substr($header, 8, 4))[1] : 0;
        $tables = $length ? unpack('n', substr($header, 12, 2))[1] : 0;

        if (
            $section->type !== 'brand'
            || ! $extension
            || $length !== $file->getSize()
            || $length <= 48
            || $length > 2 * 1024 * 1024
            || $tables < 1
        ) {
            throw ValidationException::withMessages([
                'file' => trans('validation.mimes', ['attribute' => trans('admin::storefront.font'), 'values' => 'WOFF, WOFF2']),
            ]);
        }

        $path = Storage::putFileAs(
            $this->mediaDirectory($section),
            $file,
            Str::random(40).'.'.$extension
        );

        if ($path === false) {
            throw new RuntimeException('Unable to store the web font.');
        }

        return ['path' => $path, 'type' => 'font'];
    }

    /**
     * Number the sections from one without changing their order, so comparing dragged positions
     * against the stored numbers does not report every section as moved.
     */
    protected function closeOrderGaps(Collection $sections): void
    {
        $position = 0;

        foreach ($sections->sortBy('sort_order') as $section) {
            $position++;

            if ((int) $section->sort_order === $position) {
                continue;
            }

            $section->sort_order = $position;

            $section->save();
        }
    }

    /**
     * Apply the callback to each given section, settling them together.
     */
    protected function runOnDrafted(Collection $sections, callable $callback): Collection
    {
        if ($sections->isEmpty()) {
            return $sections;
        }

        return DB::transaction(fn () => $sections->map($callback));
    }

    /**
     * Serialize design changes on the channel even when it has no sections yet.
     */
    protected function lockedSections(int $channelId, string $theme): Collection
    {
        DB::table('channels')->where('id', $channelId)->lockForUpdate()->first();

        return $this->model->where('channel_id', $channelId)
            ->where('theme_code', $theme)
            ->orderBy('id')
            ->lockForUpdate()
            ->get()
            ->keyBy('id');
    }

    /**
     * Keep shared layout blocks and non-home content when a template replaces the homepage.
     */
    protected function isHomeSection(Section $section): bool
    {
        return $section->status
            && ! $section->getTypeInstance()?->rendersInLayout()
            && $section->translations->every(fn ($translation) => ($translation->options['placement'] ?? 'home') === 'home');
    }

    /**
     * Keep template-created rows with no earlier publication out of the editor after discard or restore.
     */
    protected function isUnpublishedTemplateSection(Section $section): bool
    {
        return $section->template_managed
            && ! $section->status
            && $section->translations->every(fn ($translation) => $translation->options === null);
    }

    /**
     * Keep a template or restoration from overwriting pending edits.
     */
    protected function requireCleanDraft(Collection $sections): void
    {
        abort_if($sections->contains(fn ($section) => $this->hasDraft($section)), 409, trans('admin::storefront.pending'));
    }

    /**
     * Capture a section's public state including every translation.
     */
    protected function publicationOf(Section $section): array
    {
        return [
            'status' => $section->status,
            'sort_order' => $section->sort_order,
            'removal' => $section->removal === 'published' || $this->isUnpublishedTemplateSection($section) ? 'published' : null,
            'options' => $section->translations->pluck('options', 'locale')->all(),
        ];
    }

    /**
     * The sections matching the criteria that are live on the storefront.
     */
    protected function live(array $criteria)
    {
        return $this->orderBy('sort_order')->findWhere($criteria + ['status' => 1]);
    }

    /**
     * The sections matching the criteria as the editor is holding them, with each staged change
     * resolved once the rows are in hand.
     */
    protected function drafted(array $criteria, string $locale)
    {
        return $this->orderBy('sort_order')
            ->findWhere($criteria)
            ->each(fn ($section) => $this->applyDraft($section, $locale))
            ->filter(fn ($section) => (bool) $section->status)
            ->sortBy('sort_order')
            ->values();
    }

    /**
     * Clean the options a section is given, through the type its theme handles it with.
     */
    protected function sanitizeOptions(?string $type, array $options, ?string $themeCode = null): array
    {
        return app(SectionSchema::class)->type($themeCode, $type)?->sanitize($options) ?? $options;
    }

    /**
     * Swap a section's options, status and order for its drafts, while previewing.
     *
     * @param  Section  $section
     */
    protected function applyDraft($section, string $locale): void
    {
        $translation = $section->translate($locale);

        if (
            $translation
            && ! is_null($translation->draft_options)
        ) {
            $translation->options = $this->sanitizeOptions($section->type, $translation->draft_options, $section->theme_code);
        }

        if (! is_null($section->draft_status)) {
            $section->status = $section->draft_status;
        }

        if ($section->removal === 'pending') {
            $section->status = false;
        }

        if (! is_null($section->draft_sort_order)) {
            $section->sort_order = $section->draft_sort_order;
        }
    }

    /**
     * Delete the uploads that neither the published nor the drafted options mention in any locale,
     * matching on the stored name, and sparing any uploaded since the given moment.
     *
     * @param  Section  $section
     */
    protected function purgeUnreferencedMedia($section, ?DateTimeInterface $keepUploadedSince = null): void
    {
        $directory = $this->mediaDirectory($section);

        if (! Storage::exists($directory)) {
            return;
        }

        $section->refresh();

        $referenced = json_encode($section->previous_publication).$section->translations
            ->map(fn ($translation) => json_encode([$translation->options, $translation->draft_options]))
            ->implode(' ');

        foreach (Storage::files($directory) as $file) {
            if (
                str_contains($referenced, basename($file))
                || $this->uploadedSince($file, $keepUploadedSince)
            ) {
                continue;
            }

            Storage::delete($file);
        }
    }

    /**
     * Whether a stored file was written at or after the given moment, which no moment means never.
     */
    protected function uploadedSince(string $file, ?DateTimeInterface $moment): bool
    {
        return ! is_null($moment)
            && Storage::lastModified($file) >= $moment->getTimestamp();
    }

    /**
     * Where a section's uploads are kept, filed under the theme they belong to.
     *
     * @param  Section  $section
     */
    protected function mediaDirectory($section): string
    {
        return 'themes/'.$section->theme_code.'/sections/'.$section->id;
    }

    /**
     * Restrict structured image references to uploads belonging to the current section.
     */
    protected function ownsImage(Section $section, mixed $path): bool
    {
        if (! is_string($path) || ! str_starts_with($path, $this->mediaDirectory($section).'/')) {
            return false;
        }

        return preg_match('/\A[A-Za-z0-9]+\.webp\z/', basename($path))
            && substr_count($path, '/') === 4;
    }

    /**
     * Scope uploaded brand and banner assets to the section being edited.
     */
    protected function scopeStructuredImages(Section $section, array $options): array
    {
        if ($section->type === 'native_layout') {
            $directory = $this->mediaDirectory($section).'/';
            $options['studio'] = Studio::clean($options['studio'] ?? [], $directory);
            $options['studio_versions'] = Studio::versions($options['studio_versions'] ?? [], $directory);
        }

        $fields = match ($section->type) {
            'brand' => ['logo', 'favicon'],
            'hero' => ['image'],
            'native_layout' => array_map(fn (string $area) => $area.'_appearance.illustration', NativeLayout::ILLUSTRATED_REGIONS),
            default => [],
        };

        foreach ($fields as $field) {
            $path = data_get($options, $field);

            if ($path !== null && ! $this->ownsImage($section, $path)) {
                data_set($options, $field, '');
            }
        }

        return $options;
    }

    /**
     * Give a duplicate its own uploads so retiring an older version cannot break it.
     */
    protected function copyMedia(Section $section, Section $copy, string $target): void
    {
        $source = $this->mediaDirectory($section);
        $replace = function (mixed $value) use (&$replace, $source, $target): mixed {
            return match (true) {
                is_array($value) => array_map($replace, $value),
                is_string($value) => str_replace($source.'/', $target.'/', $value),
                default => $value,
            };
        };

        foreach (Storage::files($source) as $file) {
            if (! Storage::copy($file, $target.'/'.basename($file))) {
                throw new RuntimeException('Unable to duplicate section media.');
            }
        }

        foreach ($copy->translations as $translation) {
            $translation->options = $replace($translation->options);
            $translation->draft_options = $replace($translation->draft_options);
        }

        $copy->save();
    }

    /**
     * Push every section below this one down a place, freeing the slot underneath it.
     *
     * @param  Section  $section
     */
    protected function makeRoomBelow($section): void
    {
        $this->model
            ->where('channel_id', $section->channel_id)
            ->where('theme_code', $section->theme_code)
            ->where('sort_order', '>', $section->sort_order)
            ->increment('sort_order');
    }
}
