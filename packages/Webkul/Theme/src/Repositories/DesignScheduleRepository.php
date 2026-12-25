<?php

namespace Webkul\Theme\Repositories;

use Illuminate\Support\Collection;
use Webkul\Core\Eloquent\Repository;
use Webkul\Theme\Contracts\DesignSchedule;

class DesignScheduleRepository extends Repository
{
    /**
     * Specify the schedule contract.
     */
    public function model(): string
    {
        return DesignSchedule::class;
    }

    /**
     * The pending schedule of a channel's design, if any.
     */
    public function pending(int $channelId, string $theme): ?DesignSchedule
    {
        return $this->findOneWhere(['channel_id' => $channelId, 'theme_code' => $theme]);
    }

    /**
     * Drop the schedule of a channel's design.
     */
    public function cancel(int $channelId, string $theme): void
    {
        $this->deleteWhere(['channel_id' => $channelId, 'theme_code' => $theme]);
    }

    /**
     * The schedules whose publication, or return to the previous design once published, is due.
     */
    public function due(): Collection
    {
        return $this->model->newQuery()
            ->with('channel')
            ->where('publish_at', '<=', now())
            ->orWhere(fn ($query) => $query->whereNull('publish_at')->where('restore_at', '<=', now()))
            ->orderBy('id')
            ->get();
    }
}
