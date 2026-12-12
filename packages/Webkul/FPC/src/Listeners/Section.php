<?php

namespace Webkul\FPC\Listeners;

use Spatie\ResponseCache\Facades\ResponseCache;
use Webkul\FPC\Concerns\ForgetsPages;
use Webkul\Theme\Repositories\SectionRepository;
use Webkul\Theme\SectionPlacement;

class Section
{
    use ForgetsPages;

    /**
     * Create a new listener instance.
     *
     * @return void
     */
    public function __construct(protected SectionRepository $sectionRepository) {}

    /**
     * After section create.
     *
     * @param  \Webkul\Theme\Contracts\Section  $section
     * @return void
     */
    public function afterCreate($section)
    {
        $this->forget($section);
    }

    /**
     * After section update.
     *
     * @param  \Webkul\Theme\Contracts\Section  $section
     * @return void
     */
    public function afterUpdate($section)
    {
        $this->forget($section);
    }

    /**
     * Before section delete.
     *
     * @param  int  $sectionId
     * @return void
     */
    public function beforeDelete($sectionId)
    {
        $this->forget($this->sectionRepository->find($sectionId));
    }

    /**
     * Drop the pages a section is rendered on, which is every page for a type the layout draws.
     *
     * @param  \Webkul\Theme\Contracts\Section|null  $section
     */
    protected function forget($section): void
    {
        if ($this->affectsSharedPages($section)) {
            ResponseCache::clear();

            return;
        }

        $this->forgetPages([$this->homePath()]);
    }

    /**
     * Clear every page if a block was or is placed outside the home page.
     */
    protected function affectsSharedPages($section): bool
    {
        if ($section?->getTypeInstance()?->rendersInLayout()) {
            return true;
        }

        if (! in_array($section?->type, SectionPlacement::TYPES, true)) {
            return false;
        }

        return $section->translations->pluck('options')
            ->merge(array_values($section->previous_publication['options'] ?? []))
            ->contains(fn ($options) => ($options['placement'] ?? 'home') !== 'home');
    }
}
