<?php

use Illuminate\Support\Facades\Storage;
use Webkul\DataTransfer\Helpers\Import as ImportHelper;
use Webkul\DataTransfer\Models\Import;
use Webkul\Food\Repositories\DishScheduleRepository;
use Webkul\Food\Repositories\ModifierGroupRepository;
use Webkul\Product\Models\Product;
use Webkul\Product\Models\ProductInventoryIndex;

/**
 * Create a group of extras with one extra, which may need a size from another group.
 */
function importedExtras(string $name, ?string $size = null): array
{
    $choice = ['id' => (string) str()->uuid(), 'label' => $name.' extra', 'price' => 1, 'active' => true, 'ingredient_id' => null, 'ingredient_units' => 0, 'requires_choice' => $size, 'removable' => false];

    app(ModifierGroupRepository::class)->saveGroup(null, ['name' => $name, 'minimum' => 0, 'maximum' => 1, 'choices' => [$choice]], []);

    return $choice;
}

/**
 * Import one dish with the given columns and return whether the file was accepted, and the errors.
 */
function importDish(array $columns): array
{
    $row = $columns + [
        'sku' => 'IMPORTED-DISH', 'locale' => 'en', 'type' => 'dish', 'attribute_family_code' => 'default', 'categories' => '', 'inventories' => 'default=7',
        'name' => 'Imported dish', 'url_key' => 'imported-dish', 'short_description' => 'Short', 'description' => 'Long', 'price' => '12.5', 'weight' => '1',
        'status' => '1', 'visible_individually' => '1', 'guest_checkout' => '1', 'manage_stock' => '1',
    ];

    $csv = fopen('php://temp', 'r+');
    fputcsv($csv, array_keys($row), escape: '\\');
    fputcsv($csv, array_values($row), escape: '\\');
    rewind($csv);

    Storage::disk('private')->put('imports/dishes.csv', stream_get_contents($csv));

    $import = Import::create([
        'type' => 'products', 'state' => 'pending', 'file_path' => 'imports/dishes.csv', 'action' => 'append',
        'validation_strategy' => 'stop-on-errors', 'allowed_errors' => 0, 'field_separator' => ',', 'process_in_queue' => false,
    ]);

    $helper = app(ImportHelper::class)->setImport($import);

    if ($valid = $helper->validate()) {
        $helper->start();

        foreach ($import->batches as $batch) {
            $helper->link($batch);
            $helper->index($batch);
        }
    }

    return [$valid, json_encode($import->fresh()->errors, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)];
}

beforeEach(function () {
    Storage::fake('private');
});

// ============================================================================
// Importing Dishes
// ============================================================================

it('should import a dish with its extras and menu hours, ready to be listed', function () {
    $size = importedExtras('Tamaño');
    importedExtras('Agregados', $size['id']);

    [$valid] = importDish(['dish_extras' => 'tamaño | Agregados', 'dish_hours' => '1-2=12:00-15:00,20:00-23:30|6=20:00-01:00']);

    $dish = Product::query()->where('sku', 'IMPORTED-DISH')->firstOrFail();

    $lunchAndDinner = [['opens' => '12:00', 'closes' => '15:00'], ['opens' => '20:00', 'closes' => '23:30']];

    expect($valid)->toBeTrue()
        ->and($dish->type)->toBe('dish')
        ->and(app(ModifierGroupRepository::class)->forDish($dish->id)->pluck('name')->all())->toBe(['Tamaño', 'Agregados'])
        ->and(app(DishScheduleRepository::class)->forDishes([$dish->id])->first()->windows)->toEqual([1 => $lunchAndDinner, 2 => $lunchAndDinner, 6 => [['opens' => '20:00', 'closes' => '01:00']]])
        ->and((int) ProductInventoryIndex::query()->where('product_id', $dish->id)->value('qty'))->toBe(7)
        ->and((float) $dish->price_indices()->value('min_price'))->toBe(12.5);
});

it('should leave what a blank cell does not name and clear what a dash names', function () {
    importedExtras('Agregados');

    importDish(['dish_extras' => 'Agregados', 'dish_hours' => '7=12:00-15:00']);

    $dish = Product::query()->where('sku', 'IMPORTED-DISH')->firstOrFail();

    importDish(['dish_extras' => '', 'dish_hours' => '-']);

    expect(app(ModifierGroupRepository::class)->forDish($dish->id))->toHaveCount(1)
        ->and(app(DishScheduleRepository::class)->forDishes([$dish->id]))->toBeEmpty();

    importDish(['dish_extras' => '-']);

    expect(app(ModifierGroupRepository::class)->forDish($dish->id))->toBeEmpty();
});

it('should refuse a row whose extras or hours cannot be used', function (array $columns, string $message, array $replace = []) {
    importedExtras('Queso', (string) str()->uuid());
    importedExtras('Doble');
    importedExtras('Doble');

    [$valid, $errors] = importDish($columns);

    expect($valid)->toBeFalse()
        ->and($errors)->toContain(trim(json_encode(trans($message, $replace), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), '"'))
        ->and(Product::query()->where('sku', 'IMPORTED-DISH')->exists())->toBeFalse();
})->with([
    'unknown group' => [['dish_extras' => 'Nada'], 'food::app.import-extras', ['name' => 'Nada']],
    'two groups with the name' => [['dish_extras' => 'Doble'], 'food::app.import-extras', ['name' => 'Doble']],
    'extra without its size' => [['dish_extras' => 'Queso'], 'food::app.invalid-size-rule'],
    'day out of the week' => [['dish_hours' => '8=12:00-15:00'], 'food::app.import-hours'],
    'day written twice' => [['dish_hours' => '1-3=12:00-15:00|2=20:00-22:00'], 'food::app.import-hours'],
    'days backwards' => [['dish_hours' => '5-1=12:00-15:00'], 'food::app.import-hours'],
    'time that does not exist' => [['dish_hours' => '1=12:00-25:00'], 'food::app.import-hours'],
    'other product type' => [['type' => 'simple', 'dish_hours' => '1=12:00-15:00'], 'food::app.import-dish-only'],
]);
