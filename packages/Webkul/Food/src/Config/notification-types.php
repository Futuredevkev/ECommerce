<?php

use Webkul\Admin\Notifications\AdminNotifications;
use Webkul\Food\Notifications\IngredientLow;
use Webkul\Food\Notifications\MealServiceIncomplete;

return [
    'food.service_incomplete' => [
        'audience' => AdminNotifications::AUDIENCE,
        'group' => 'system',
        'class' => MealServiceIncomplete::class,
        'permission' => 'configuration',
    ],

    'food.ingredient_low' => [
        'audience' => AdminNotifications::AUDIENCE,
        'group' => 'orders',
        'class' => IngredientLow::class,
        'permission' => 'catalog.food_modifiers',
        'events' => ['food.ingredient.low'],
    ],
];
