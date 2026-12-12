<?php

namespace Webkul\Food\Providers;

use Webkul\Core\Providers\CoreModuleServiceProvider;
use Webkul\Food\Models\DishSchedule;
use Webkul\Food\Models\Ingredient;
use Webkul\Food\Models\MealReservation;
use Webkul\Food\Models\ModifierGroup;

class ModuleServiceProvider extends CoreModuleServiceProvider
{
    /**
     * Register models available through Concord.
     */
    protected $models = [MealReservation::class, ModifierGroup::class, Ingredient::class, DishSchedule::class];
}
