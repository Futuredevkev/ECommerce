<?php

namespace Webkul\Admin\Notifications\Types;

abstract class SetupProblem extends SystemProblem
{
    /**
     * The channels left to set up while the problem stands.
     */
    public function message(array $data): ?string
    {
        return empty($data['resolved_at'])
            ? trans('admin::app.notifications.types.setup.message', ['channels' => $data['channels'] ?? ''])
            : null;
    }
}
