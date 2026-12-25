<?php

namespace Webkul\Food\Notifications;

use Webkul\Admin\Notifications\Types\SetupProblem;

class MealServiceIncomplete extends SetupProblem
{
    /**
     * The screen where meal orders are set up.
     */
    public function url(array $data): ?string
    {
        return route('admin.configuration.index', ['slug' => 'sales', 'slug2' => 'carriers']);
    }

    /**
     * The translation key segment holding this problem's title.
     */
    protected function name(): string
    {
        return 'meal-service-incomplete';
    }
}
