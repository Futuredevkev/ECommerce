<?php

return [
    [
        'key' => 'sales.kitchen',
        'name' => 'food::app.kitchen',
        'route' => ['admin.sales.kitchen.index', 'admin.sales.kitchen.ticket', 'admin.sales.kitchen.report'],
        'sort' => 10,
    ],
    [
        'key' => 'sales.orders.meal_status',
        'name' => 'food::app.title',
        'route' => ['admin.sales.orders.meal_status', 'admin.sales.orders.meal_hold'],
        'sort' => 4,
    ],
    [
        'key' => 'catalog.food_modifiers',
        'name' => 'food::app.modifiers',
        'route' => ['admin.catalog.food_modifiers.index', 'admin.catalog.food_modifiers.store', 'admin.catalog.food_modifiers.delete', 'admin.catalog.food_modifiers.ingredients', 'admin.catalog.food_modifiers.search'],
        'sort' => 6,
    ],
];
