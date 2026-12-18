<?php

return [
    'fashion' => ['theme' => 'orilla', 'type' => 'configurable', 'attributes' => ['brand', 'color', 'size', 'material']],
    'electronics' => ['theme' => 'nexo', 'type' => 'simple', 'attributes' => ['brand', 'color', 'power_w', 'voltage', 'warranty_months']],
    'food' => ['theme' => 'mesa', 'type' => 'dish', 'attributes' => ['ingredients']],
    'grocery' => ['theme' => 'almacen', 'type' => 'simple', 'attributes' => ['brand', 'ingredients', 'net_content']],
    'interiors' => ['theme' => 'nordico', 'type' => 'simple', 'attributes' => ['brand', 'color', 'material']],
    'beauty' => ['theme' => 'aura', 'type' => 'simple', 'attributes' => ['brand', 'color', 'ingredients', 'net_content']],
    'sports' => ['theme' => 'cumbre', 'type' => 'simple', 'attributes' => ['brand', 'color', 'size', 'material']],
    'general' => ['theme' => 'barrio', 'type' => 'simple', 'attributes' => ['brand', 'color']],
];
