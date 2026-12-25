<?php

use Webkul\Food\Repositories\IngredientRepository;
use Webkul\Food\Repositories\ModifierGroupRepository;

beforeEach(function () {
    $this->useIsolatedPageCache();

    $this->channelId = core()->getCurrentChannel()->id;
    $this->ingredients = app(IngredientRepository::class);
    $this->ingredient = $this->ingredients->create(['name' => 'Cached olives', 'stock' => 4]);

    $this->dish = $this->createProduct('dish');

    app(ModifierGroupRepository::class)->saveGroup(null, [
        'name' => 'Cached toppings',
        'minimum' => 0,
        'maximum' => 2,
        'choices' => [[
            'id' => 'olives',
            'label' => 'Olives',
            'price' => 1,
            'active' => true,
            'ingredient_id' => $this->ingredient->id,
            'ingredient_units' => 2,
        ]],
    ], [$this->dish->id]);

    $this->dishPage = $this->cachePage('/'.$this->dish->url_key);
    $this->bystander = $this->cachePage('/page/some-other-page');
});

// ============================================================================
// Dish Availability
// ============================================================================

it('should keep every page while the extras of a dish stay available', function () {
    $this->ingredients->consume([$this->ingredient->id => 2], $this->channelId);

    $this->assertPageCached($this->dishPage);
    $this->assertPageCached($this->bystander);
});

it('should drop only the page of the dish when one of its extras runs out or comes back', function () {
    $this->ingredients->consume([$this->ingredient->id => 3], $this->channelId);

    $this->assertPageNotCached($this->dishPage);
    $this->assertPageCached($this->bystander);

    $dishPage = $this->cachePage('/'.$this->dish->url_key);

    $this->ingredients->restore([$this->ingredient->id => 3], $this->channelId);

    $this->assertPageNotCached($dishPage);
    $this->assertPageCached($this->bystander);
});
