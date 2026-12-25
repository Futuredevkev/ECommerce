<?php

use Webkul\Admin\Notifications\AdminNotifications;
use Webkul\Food\Notifications\IngredientLow;

return [
    'food.ingredient_low' => [
        'audience' => AdminNotifications::AUDIENCE,
        'group' => 'orders',
        'class' => IngredientLow::class,
        'permission' => 'catalog.food_modifiers',
        'events' => ['food.ingredient.low'],
    ],
];
