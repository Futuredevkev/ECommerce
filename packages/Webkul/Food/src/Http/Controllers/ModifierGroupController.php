<?php

namespace Webkul\Food\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Webkul\Food\Repositories\IngredientRepository;
use Webkul\Food\Repositories\ModifierGroupRepository;
use Webkul\Product\Repositories\ProductRepository;

class ModifierGroupController
{
    /**
     * Show the modifier library and a form for the selected group.
     */
    public function index(Request $request, ModifierGroupRepository $groups, IngredientRepository $stock): View
    {
        $request->validate(['group' => 'nullable|integer|min:1']);

        $group = $request->filled('group') ? $groups->with('products')->findOrFail($request->integer('group')) : null;
        $library = $groups->orderBy('name')->paginate(25);
        $ingredients = $stock->orderBy('name')->all();
        $baseChoices = $groups->baseChoices($group?->id);

        return view('food::admin.modifiers', compact('group', 'library', 'ingredients', 'baseChoices'));
    }

    /**
     * Save a reusable group, its purchasable choices and the assigned dishes.
     */
    public function store(Request $request, ModifierGroupRepository $groups, ProductRepository $products): RedirectResponse
    {
        $validated = $request->validate([
            'group_id' => 'nullable|integer|min:1',
            'name' => 'required|string|max:120',
            'minimum' => 'required|integer|min:0|max:20|lte:maximum',
            'maximum' => 'required|integer|min:1|max:20',
            'skus' => 'nullable|string|max:4000',
            'choices' => 'required|array|min:1|max:30',
            'choices.*.id' => 'nullable|uuid|distinct',
            'choices.*.label' => 'nullable|string|max:120',
            'choices.*.price' => 'nullable|numeric|min:0|max:99999999|decimal:0,4',
            'choices.*.active' => 'nullable|boolean',
            'choices.*.ingredient_id' => 'nullable|integer|exists:food_ingredients,id',
            'choices.*.ingredient_units' => 'nullable|integer|min:1|max:100',
            'choices.*.requires_choice' => 'nullable|uuid',
        ]);

        $groupId = $validated['group_id'] ?? null;
        $existing = $groupId ? collect($groups->findOrFail($groupId)->choices)->keyBy('id') : collect();
        $baseChoices = $groups->baseChoices($groupId);
        $choices = collect($validated['choices'])
            ->filter(fn ($choice) => filled($choice['label'] ?? null))
            ->map(fn ($choice) => [
                'id' => $existing->has($choice['id'] ?? '') ? $choice['id'] : (string) Str::uuid(),
                'label' => $choice['label'],
                'price' => (float) ($choice['price'] ?? 0),
                'active' => (bool) ($choice['active'] ?? false),
                'ingredient_id' => isset($choice['ingredient_id']) ? (int) $choice['ingredient_id'] : null,
                'ingredient_units' => isset($choice['ingredient_id']) ? (int) ($choice['ingredient_units'] ?? 1) : 0,
                'requires_choice' => $choice['requires_choice'] ?? null,
            ])->values()->all();

        if (! $choices) {
            throw ValidationException::withMessages(['choices' => trans('product::app.checkout.cart.missing-options')]);
        }

        if (collect($choices)->pluck('requires_choice')->filter()->contains(fn ($id) => ! $baseChoices->has($id))) {
            throw ValidationException::withMessages(['choices' => trans('food::app.invalid-size-rule')]);
        }

        $skus = array_unique(preg_split('/[\r\n,]+/', $validated['skus'] ?? '', -1, PREG_SPLIT_NO_EMPTY));
        $skus = array_values(array_filter(array_map('trim', $skus), fn ($sku) => $sku !== ''));
        $assignments = $products->findWhereIn('sku', $skus)->where('type', 'dish')->keyBy('sku');

        if (array_diff($skus, $assignments->keys()->all())) {
            throw ValidationException::withMessages(['skus' => trans('food::app.invalid-dishes')]);
        }

        $group = $groups->saveGroup($groupId, [
            'name' => $validated['name'],
            'minimum' => $validated['minimum'],
            'maximum' => $validated['maximum'],
            'choices' => $choices,
        ], $assignments->pluck('id')->all());

        Event::dispatch('food.menu.update.after', $group);

        return redirect()->route('admin.catalog.food_modifiers.index', ['group' => $group->id])
            ->with('success', trans('admin::app.catalog.products.update-success'));
    }

    /**
     * Create a shared ingredient or correct its current stock level.
     */
    public function saveIngredient(Request $request, IngredientRepository $stock): RedirectResponse
    {
        $validated = $request->validate([
            'id' => 'nullable|integer|min:1',
            'name' => 'required|string|max:120',
            'stock' => 'required|integer|min:0|max:1000000000',
        ]);

        $data = ['name' => $validated['name'], 'stock' => $validated['stock']];

        $ingredient = isset($validated['id'])
            ? $stock->update($data, $validated['id'])
            : $stock->create($data);

        Event::dispatch('food.menu.update.after', $ingredient);

        return redirect()->route('admin.catalog.food_modifiers.index');
    }
}
