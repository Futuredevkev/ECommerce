<?php

namespace Webkul\Food\Type;

use Illuminate\Support\Facades\DB;
use Webkul\Checkout\Contracts\CartItem;
use Webkul\Checkout\Facades\Cart;
use Webkul\Food\Exceptions\FulfillmentUnavailable;
use Webkul\Food\Fulfillment;
use Webkul\Food\Modifiers;
use Webkul\Food\Repositories\DishScheduleRepository;
use Webkul\Food\Repositories\ModifierGroupRepository;
use Webkul\Product\DataTypes\CartItemValidationResult;
use Webkul\Product\Type\Simple;

class Dish extends Simple
{
    /**
     * Surcharge for the current invocation of the native cart pricing flow.
     */
    protected float $modifierPrice = 0;

    /**
     * Save the optional menu restrictions with the ordinary product update.
     */
    public function update(array $data, $id, $attributes = [])
    {
        return DB::transaction(function () use ($data, $id, $attributes) {
            if (isset($data['dish_options'])) {
                abort_unless(bouncer()->hasPermission('catalog.food_modifiers'), 403);
                app(ModifierGroupRepository::class)->saveDishOptions((int) $id, $data['dish_options']);
            }

            $product = parent::update($data, $id, $attributes);

            if (array_key_exists('dish_schedule', $data)) {
                $windows = array_map(
                    fn ($ranges) => array_values(array_filter($ranges, fn ($range) => ! empty($range['opens']) && ! empty($range['closes']))),
                    $data['dish_schedule'],
                );

                app(DishScheduleRepository::class)->persist($product->id, array_filter($windows));
            }

            return $product;
        });
    }

    /**
     * Validate menu days and reject incomplete or empty opening ranges.
     */
    public function getTypeValidationRules()
    {
        return parent::getTypeValidationRules() + [
            'dish_options' => 'sometimes|array:editing,groups,new',
            'dish_options.editing' => 'required_with:dish_options|accepted',
            'dish_options.groups' => 'sometimes|array',
            'dish_options.groups.*' => 'integer|distinct|exists:food_modifier_groups,id',
            'dish_options.new' => 'sometimes|array|max:20',
            'dish_options.new.*' => 'array:name,kind,choices',
            'dish_options.new.*.name' => 'required|string|max:120',
            'dish_options.new.*.kind' => 'required|in:single,multiple,removable',
            'dish_options.new.*.choices' => 'required|array|min:1|max:30',
            'dish_options.new.*.choices.*' => 'array:label,price,ingredient_id',
            'dish_options.new.*.choices.*.label' => 'required|string|max:120',
            'dish_options.new.*.choices.*.price' => 'nullable|numeric|min:0|max:99999999|decimal:0,4',
            'dish_options.new.*.choices.*.ingredient_id' => 'nullable|integer|exists:food_ingredients,id',
            'dish_schedule' => [
                'array:1,2,3,4,5,6,7',
                function ($attribute, $ranges, $fail) {
                    foreach (array_merge(...array_values(array_filter($ranges, 'is_array'))) as $range) {
                        $opens = $range['opens'] ?? null;
                        $closes = $range['closes'] ?? null;

                        if (($opens || $closes) && (! $opens || ! $closes || $opens === $closes)) {
                            $fail(trans('food::app.invalid-schedule'));

                            return;
                        }
                    }
                },
            ],
            'dish_schedule.*' => 'array|max:2',
            'dish_schedule.*.*' => 'array:opens,closes',
            'dish_schedule.*.*.opens' => 'nullable|date_format:H:i',
            'dish_schedule.*.*.closes' => 'nullable|date_format:H:i',
        ];
    }

    /**
     * Keep food products out of stores where the module is off.
     */
    public function isSaleable()
    {
        return app(Fulfillment::class)->enabled(core()->getCurrentChannelCode()) && parent::isSaleable();
    }

    /**
     * An unavailable dish cannot be prepared on backorder.
     */
    public function allowsBackorders(): bool
    {
        return false;
    }

    /**
     * Let shoppers review the dish and available extras before adding it.
     */
    public function canBeAddedToCartWithoutOptions()
    {
        return false;
    }

    /**
     * Use native quantity and inventory checks with the current modifier surcharge.
     */
    public function prepareForCart($data)
    {
        if (! $this->availableInCartChannel()) {
            return trans('food::app.unavailable');
        }

        $modifiers = app(Modifiers::class);

        try {
            $snapshot = $modifiers->resolve($this->product->id, $data['food_choices'] ?? []);
        } catch (FulfillmentUnavailable $exception) {
            return $exception->getMessage();
        }

        $data['food_choices'] = $modifiers->quantities($snapshot);
        $data['food_snapshot'] = $snapshot;

        try {
            $existing = Cart::getItemByProduct(['additional' => $data]);
            $modifiers->validateStock((int) ($data['quantity'] ?? 1) + ($existing?->quantity ?? 0), $snapshot);
        } catch (FulfillmentUnavailable $exception) {
            return $exception->getMessage();
        }

        $this->modifierPrice = $modifiers->price($snapshot);

        try {
            return parent::prepareForCart($data);
        } finally {
            $this->modifierPrice = 0;
        }
    }

    /**
     * Add the modifier surcharge to the native base unit price.
     */
    public function getFinalPrice($qty = null)
    {
        return parent::getFinalPrice($qty) + $this->modifierPrice;
    }

    /**
     * Keep separate cart lines for distinct choices or quantities of extras.
     */
    public function compareOptions($options1, $options2)
    {
        return $this->product->id == ($options2['product_id'] ?? null)
            && ($options1['food_choices'] ?? []) == ($options2['food_choices'] ?? [])
            && parent::compareOptions($options1, $options2);
    }

    /**
     * Offer Bagisto's native customizable options in the dish editor as well.
     */
    public function getAdditionalViews()
    {
        return ['admin::catalog.products.edit.types.simple', 'food::admin.dish-schedule'];
    }

    /**
     * Save the purchased modifier labels, quantities and prices with the cart and order.
     */
    public function getAdditionalOptions($data)
    {
        $data = parent::getAdditionalOptions($data);
        $data['attributes'] = ($data['attributes'] ?? []) + app(Modifiers::class)->attributes($data['food_snapshot'] ?? []);

        return $data;
    }

    /**
     * Reprice the current selections and refuse items whose modifier requirements changed.
     */
    public function validateCartItem(CartItem $item): CartItemValidationResult
    {
        $modifiers = app(Modifiers::class);
        $data = $item->additional;

        try {
            if (! app(Fulfillment::class)->enabled($item->cart?->channel?->code ?? core()->getCurrentChannelCode())) {
                throw new FulfillmentUnavailable(trans('food::app.unavailable'));
            }

            $snapshot = $modifiers->resolve($item->product_id, $data['food_choices'] ?? []);
            $modifiers->validateStock($item->quantity, $snapshot);
        } catch (FulfillmentUnavailable) {
            $invalid = new CartItemValidationResult;
            $invalid->itemIsInactive();

            return $invalid;
        }

        $attributes = array_filter(
            $data['attributes'] ?? [],
            fn ($key) => ! str_starts_with((string) $key, 'food-'),
            ARRAY_FILTER_USE_KEY,
        ) + $modifiers->attributes($snapshot);

        if (
            $snapshot != ($data['food_snapshot'] ?? [])
            || $attributes != ($data['attributes'] ?? [])
        ) {
            $data['food_snapshot'] = $snapshot;
            $data['attributes'] = $attributes;

            $item->additional = $data;
            $item->save();
        }

        $this->modifierPrice = $modifiers->price($snapshot);

        try {
            return parent::validateCartItem($item);
        } finally {
            $this->modifierPrice = 0;
        }
    }

    /**
     * Read module availability against the actual current cart or storefront channel.
     */
    protected function availableInCartChannel(): bool
    {
        return app(Fulfillment::class)->enabled(Cart::getCart()?->channel?->code ?? core()->getCurrentChannelCode());
    }
}
