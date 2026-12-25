<?php

namespace Webkul\Theme;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Event;
use Webkul\Core\Contracts\Channel;
use Webkul\Theme\Contracts\DesignSchedule;
use Webkul\Theme\Repositories\DesignScheduleRepository;
use Webkul\Theme\Repositories\SectionRepository;

class DesignPublisher
{
    /**
     * Create a publisher over the sections and their schedules.
     */
    public function __construct(
        protected SectionRepository $sectionRepository,
        protected DesignScheduleRepository $designScheduleRepository
    ) {}

    /**
     * Publish the draft of a channel's design now, which drops any schedule made for it.
     */
    public function publish(Channel $channel, string $theme): Collection
    {
        $this->designScheduleRepository->cancel($channel->id, $theme);

        $this->sectionRepository->draftedSections($channel->id, $theme)
            ->each(fn ($section) => Event::dispatch('section.update.before', $section->id));

        return $this->sectionRepository->publishDesign($channel->id, $theme)
            ->each(fn ($section) => Event::dispatch('section.update.after', $section));
    }

    /**
     * Bring back the previous design of a channel now, which drops any schedule made for it.
     */
    public function restore(Channel $channel, string $theme): Collection
    {
        Event::dispatch('section.publication.restore.before', $channel);

        $restored = $this->sectionRepository->restoreDesign($channel->id, $theme)
            ->each(fn ($section) => Event::dispatch('section.update.after', $section));

        $this->designScheduleRepository->cancel($channel->id, $theme);

        Event::dispatch('section.publication.restore.after', [$channel, $restored]);

        return $restored;
    }

    /**
     * Carry out a schedule that is due. A draft started meanwhile holds the return to the previous
     * design until it is published, which drops the schedule, or discarded.
     */
    public function run(DesignSchedule $schedule): void
    {
        $channel = $schedule->channel;
        $theme = $schedule->theme_code;

        if (! $schedule->publish_at) {
            if ($this->sectionRepository->draftedSections($channel->id, $theme)->isEmpty()) {
                $this->restore($channel, $theme);
            }

            return;
        }

        if (
            $this->publish($channel, $theme)->isNotEmpty()
            && $schedule->restore_at
        ) {
            $this->designScheduleRepository->create([
                'channel_id' => $channel->id,
                'theme_code' => $theme,
                'restore_at' => $schedule->restore_at,
            ]);
        }
    }
}
