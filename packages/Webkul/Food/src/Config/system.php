<?php

$fields = [
    'active' => 'boolean',
    'mixed' => 'boolean',
    'pickup' => 'boolean',
    'delivery' => 'boolean',
    'country' => 'text',
    'postcodes' => 'textarea',
    'delivery_fee' => 'text',
    'delivery_minimum' => 'text',
    'delivery_zones' => 'textarea',
    'opening_time' => 'text',
    'closing_time' => 'text',
    'days' => 'text',
    'slot_minutes' => 'select',
    'capacity' => 'text',
];

$validation = [
    'country' => 'nullable|regex:/^[A-Za-z]{2}$/',
    'postcodes' => 'nullable|string|max:500',
    'delivery_fee' => 'numeric|min:0|max:99999999|decimal:0,4',
    'delivery_minimum' => 'numeric|min:0|max:99999999|decimal:0,4',
    'delivery_zones' => 'nullable|string|max:4000|regex:/^(?:[A-Za-z]{2};[A-Za-z0-9*, -]+;\d{1,8}(?:\.\d{1,4})?;\d{1,8}(?:\.\d{1,4})?(?:\r?\n)?)+$/D',
    'opening_time' => 'date_format:H:i',
    'closing_time' => 'date_format:H:i|after:sales.carriers.meal.opening_time',
    'days' => 'regex:/^[1-7](,\s*[1-7])*$/|max:20',
    'slot_minutes' => 'in:15,30,60',
    'capacity' => 'integer|min:1|max:1000',
];

return [
    [
        'key' => 'sales.carriers.meal',
        'name' => 'food::app.title',
        'info' => 'food::app.settings',
        'sort' => 3,
        'fields' => array_map(
            fn (string $field, string $type) => [
                'name' => $field,
                'title' => 'food::app.'.str_replace('_', '-', $field),
                'type' => $type,
                'options' => $field === 'slot_minutes' ? [
                    ['title' => '15', 'value' => '15'],
                    ['title' => '30', 'value' => '30'],
                    ['title' => '60', 'value' => '60'],
                ] : [],
                'validation' => $validation[$field] ?? '',
                'channel_based' => true,
                'locale_based' => false,
            ],
            array_keys($fields),
            array_values($fields),
        ),
    ],
];
