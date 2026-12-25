<?php

namespace Webkul\Theme\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Webkul\Core\Models\ChannelProxy;
use Webkul\Theme\Contracts\DesignSchedule as DesignScheduleContract;

class DesignSchedule extends Model implements DesignScheduleContract
{
    /**
     * The table holding the pending change of design of each channel and theme.
     */
    protected $table = 'theme_design_schedules';

    /**
     * When the draft goes public, empty once it has, and when the previous design comes back.
     */
    protected $fillable = ['channel_id', 'theme_code', 'publish_at', 'restore_at'];

    /**
     * Castable.
     */
    protected $casts = ['publish_at' => 'immutable_datetime', 'restore_at' => 'immutable_datetime'];

    /**
     * The channel whose design changes.
     */
    public function channel(): BelongsTo
    {
        return $this->belongsTo(ChannelProxy::modelClass());
    }
}
