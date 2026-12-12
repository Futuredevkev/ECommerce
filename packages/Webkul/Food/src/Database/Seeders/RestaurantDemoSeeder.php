<?php

namespace Webkul\Food\Database\Seeders;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Event;
use LogicException;
use Webkul\Attribute\Repositories\AttributeFamilyRepository;
use Webkul\Core\Repositories\CoreConfigRepository;
use Webkul\Food\Repositories\IngredientRepository;
use Webkul\Food\Repositories\ModifierGroupRepository;
use Webkul\Product\Repositories\ProductRepository;

class RestaurantDemoSeeder extends Seeder
{
    /**
     * Seed an opt-in example restaurant only in a disposable testing installation.
     */
    public function run(
        ProductRepository $products,
        AttributeFamilyRepository $families,
        IngredientRepository $ingredients,
        ModifierGroupRepository $groups,
        CoreConfigRepository $configuration,
    ): void {
        if (! app()->environment('testing')) {
            throw new LogicException('The restaurant fixture requires a separate Bagisto installation with APP_ENV=testing.');
        }

        Model::reguard();

        $channel = core()->getDefaultChannel();
        $source = $channel->inventory_sources()->firstOrFail();
        $family = $families->findOneWhere(['code' => 'default']);
        $existing = $products->findOneWhere(['sku' => 'qa-mushroom-pizza']);
        $dish = $existing ?? $products->create([
            'type' => 'dish',
            'sku' => 'qa-mushroom-pizza',
            'attribute_family_id' => $family->id,
        ]);

        $products->update([
            'sku' => $dish->sku,
            'name' => 'Mushroom pizza',
            'url_key' => 'qa-mushroom-pizza',
            'short_description' => 'Tomato, mozzarella and fresh mushrooms.',
            'description' => 'Choose a size and add toppings before ordering.',
            'status' => 1,
            'visible_individually' => 1,
            'guest_checkout' => 1,
            'manage_stock' => 1,
            'price' => 14,
            'weight' => 1,
            'inventories' => [$source->id => 20],
        ], $dish->id);

        Event::dispatch('catalog.product.update.after', $dish->fresh());

        $ingredient = $ingredients->findOneWhere(['name' => 'QA mushrooms'])
            ?? $ingredients->create(['name' => 'QA mushrooms', 'stock' => 40]);

        $groups->saveGroup($groups->findOneWhere(['name' => 'QA size'])?->id, [
            'name' => 'QA size',
            'minimum' => 1,
            'maximum' => 1,
            'choices' => [
                ['id' => '88015ade-9bd8-4eb8-8d75-aeee0d0f37ff', 'label' => 'Regular', 'price' => 0, 'active' => true],
                ['id' => '379783ed-0e5c-4ae3-905b-bd0003214d69', 'label' => 'Large', 'price' => 4, 'active' => true],
            ],
        ], [$dish->id]);

        $groups->saveGroup($groups->findOneWhere(['name' => 'QA toppings'])?->id, [
            'name' => 'QA toppings',
            'minimum' => 0,
            'maximum' => 3,
            'choices' => [
                [
                    'id' => 'ca83f8d7-8612-493b-9fc6-1b3dfc674b50',
                    'label' => 'Extra mushrooms',
                    'price' => 2,
                    'active' => true,
                    'ingredient_id' => $ingredient->id,
                    'ingredient_units' => 1,
                ],
            ],
        ], [$dish->id]);

        $configuration->create([
            'channel' => $channel->code,
            'sales' => [
                'carriers' => [
                    'meal' => [
                        'active' => '1',
                        'pickup' => '1',
                        'delivery' => '1',
                        'country' => 'US',
                        'postcodes' => '10*',
                        'delivery_fee' => '4.00',
                        'delivery_minimum' => '10.00',
                        'opening_time' => '11:00',
                        'closing_time' => '21:00',
                        'days' => '1,2,3,4,5,6,7',
                        'slot_minutes' => '30',
                        'capacity' => '4',
                    ],
                ],
                'checkout' => ['shopping_cart' => ['order_note' => '1']],
            ],
        ]);
    }
}
