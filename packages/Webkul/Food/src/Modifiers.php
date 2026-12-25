<?php

namespace Webkul\Food;

use Illuminate\Support\Collection;
use Webkul\Checkout\Facades\Cart;
use Webkul\Food\Contracts\ModifierGroup;
use Webkul\Food\Exceptions\FulfillmentUnavailable;
use Webkul\Food\Repositories\IngredientRepository;
use Webkul\Food\Repositories\ModifierGroupRepository;

class Modifiers
{
    /**
     * Create the dish modifier validator.
     */
    public function __construct(
        protected ModifierGroupRepository $groups,
        protected IngredientRepository $ingredients,
    ) {}

    /**
     * Mark the exhausted ingredient choices of a dish in the order forms, in the current channel unless
     * another one is given.
     */
    public function forDisplay(int $productId, ?int $channelId = null): Collection
    {
        $groups = $this->groups->forDish($productId);
        $ids = $groups->pluck('choices')->flatten(1)->pluck('ingredient_id')->filter()->unique()->all();
        $stock = $this->ingredients->stock($ids, $channelId);

        $availableIds = $groups->pluck('choices')->flatten(1)
            ->filter(fn ($choice) => $choice['active']
                && empty($choice['requires_choice'])
                && (empty($choice['ingredient_id']) || $stock->get($choice['ingredient_id'], 0) >= $choice['ingredient_units']))
            ->pluck('id')->all();

        return $groups->each(function ($group) use ($stock, $availableIds) {
            $group->name = $this->localized($group->name, $group->names);

            $group->choices = array_map(function ($choice) use ($stock, $availableIds) {
                $choice['label'] = $this->localized($choice['label'], $choice['labels'] ?? null);

                if ($id = $choice['ingredient_id'] ?? null) {
                    $choice['active'] = $choice['active'] && $stock->get($id, 0) >= $choice['ingredient_units'];
                }

                if ($required = $choice['requires_choice'] ?? null) {
                    $choice['active'] = $choice['active'] && in_array($required, $availableIds, true);
                }

                return $choice;
            }, $group->choices);
        });
    }

    /**
     * Refuse selections above available ingredient stock before checkout.
     */
    public function validateStock(int $quantity, array $snapshot): void
    {
        $required = $this->ingredients->quantities([
            ['type' => 'dish', 'quantity' => $quantity, 'additional' => ['food_snapshot' => $snapshot]],
        ]);

        if (! $required) {
            return;
        }

        $stock = $this->ingredients->stock(array_keys($required), Cart::getCart()?->channel_id);

        foreach ($required as $id => $units) {
            if ($stock->get($id, 0) < $units) {
                throw new FulfillmentUnavailable(trans('food::app.unavailable'));
            }
        }
    }

    /**
     * Resolve the allowed quantities and take a snapshot of the current names and prices.
     */
    public function resolve(int $productId, mixed $requested): array
    {
        return $this->resolveChoices($this->groups->forDish($productId)->keyBy('id'), $requested);
    }

    /**
     * Revalidate each dish line against the same menu snapshot before consuming inventory.
     */
    public function validateOrder(Collection $dishes): void
    {
        $groups = $this->groups->forDishes($dishes->pluck('product_id')->all());

        foreach ($dishes as $item) {
            $additional = $item['additional'] ?? [];
            $assigned = $groups->get($item['product_id'], collect());
            $snapshot = $this->resolveChoices($assigned, $additional['food_choices'] ?? []);

            if ($snapshot != ($additional['food_snapshot'] ?? [])) {
                throw new FulfillmentUnavailable(trans('food::app.unavailable'));
            }
        }
    }

    /**
     * Group and choice ids with quantities identify a cart line.
     */
    public function quantities(array $snapshot): array
    {
        return array_map(fn ($choices) => array_column($choices, 'quantity', 'id'), $snapshot);
    }

    /**
     * Compute the base currency surcharge for one unit of the dish.
     */
    public function price(array $snapshot): float
    {
        return round(collect($snapshot)->flatten(1)->sum(fn ($choice) => $choice['quantity'] * $choice['price']), 4);
    }

    /**
     * The attributes of a purchased item with its extras in the store's own names, for the kitchen.
     */
    public function kitchenAttributes(array $additional): array
    {
        return array_replace($additional['attributes'] ?? [], $this->attributes($additional['food_snapshot'] ?? [], false));
    }

    /**
     * Format purchased extras through Bagisto's existing order attribute display, in the current locale
     * unless the store's own names are asked for.
     */
    public function attributes(array $snapshot, bool $localized = true): array
    {
        $attributes = [];

        foreach ($snapshot as $group => $choices) {
            foreach ($choices as $choice) {
                $name = $this->localized($choice['group'], $localized ? ($choice['group_names'] ?? null) : null);
                $label = $this->localized($choice['label'], $localized ? ($choice['labels'] ?? null) : null);

                $attributes['food-'.$group.'-'.$choice['id']] = [
                    'attribute_name' => $name,
                    'option_label' => $choice['quantity'].' × '.$label.' ('.core()->formatBasePrice($choice['price']).')',
                ];
            }
        }

        return $attributes;
    }

    /**
     * A name in the current locale, or the store's own name when it has no translation.
     */
    protected function localized(string $name, ?array $translations): string
    {
        return $translations[app()->getLocale()] ?? $name;
    }

    /**
     * Validate selected choices against the groups assigned to one dish.
     */
    protected function resolveChoices(Collection $groups, mixed $requested): array
    {
        if (
            ! is_array($requested)
            || array_diff_key($requested, $groups->all())
        ) {
            throw new FulfillmentUnavailable(trans('product::app.checkout.cart.missing-options'));
        }

        $selected = [];
        $activeChoices = collect($requested)->filter(fn ($items) => is_array($items))
            ->flatMap(fn ($items) => array_keys(array_filter($items, fn ($qty) => is_numeric($qty) && $qty > 0)))
            ->all();

        foreach ($groups as $group) {
            $choices = collect($group->choices)->keyBy('id');
            $quantities = $requested[$group->id] ?? [];

            if (
                ! is_array($quantities)
                || array_diff_key($quantities, $choices->all())
            ) {
                throw new FulfillmentUnavailable(trans('product::app.checkout.cart.missing-options'));
            }

            $selection = $this->selectedChoices($choices, $quantities, $group, $activeChoices);
            $quantity = array_sum(array_column($selection, 'quantity'));

            if ($quantity < $group->minimum || $quantity > $group->maximum) {
                throw new FulfillmentUnavailable(trans('product::app.checkout.cart.missing-options'));
            }

            if ($selection) {
                $selected[$group->id] = $selection;
            }
        }

        return $selected;
    }

    /**
     * Accept only whole quantities of enabled choices.
     */
    protected function selectedChoices(Collection $choices, array $quantities, ModifierGroup $group, array $activeChoices): array
    {
        $selected = [];

        foreach ($choices as $id => $choice) {
            $raw = $quantities[$id] ?? 0;
            $quantity = filter_var($raw, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 20]]);

            if (
                $quantity === false
                || ($quantity && ! $choice['active'])
                || ($quantity > 1 && ! empty($choice['removable']))
            ) {
                throw new FulfillmentUnavailable(trans('product::app.checkout.cart.missing-options'));
            }

            if (
                $quantity
                && ($required = $choice['requires_choice'] ?? null)
                && ! in_array($required, $activeChoices, true)
            ) {
                throw new FulfillmentUnavailable(trans('food::app.invalid-size-rule'));
            }

            if ($quantity) {
                $selected[] = [
                    'id' => $id,
                    'group' => $group->name,
                    'label' => $choice['label'],
                    'price' => $choice['price'],
                    'quantity' => $quantity,
                    'ingredient_id' => $choice['ingredient_id'] ?? null,
                    'ingredient_units' => $choice['ingredient_units'] ?? 0,
                ] + array_filter(['group_names' => $group->names, 'labels' => $choice['labels'] ?? null]);
            }
        }

        return $selected;
    }
}
