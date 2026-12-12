<?php

namespace Webkul\Food\Models;

use Illuminate\Database\Eloquent\Model;
use Webkul\Food\Contracts\DishSchedule as DishScheduleContract;

class DishSchedule extends Model implements DishScheduleContract
{
    /**
     * Keep the restricted weekly availability for a dish.
     */
    protected $table = 'food_dish_schedules';

    /**
     * Keep the product and its opening windows.
     */
    protected $fillable = ['product_id', 'windows'];

    /**
     * Deserialize the weekly time ranges.
     */
    protected $casts = ['windows' => 'array'];
}
