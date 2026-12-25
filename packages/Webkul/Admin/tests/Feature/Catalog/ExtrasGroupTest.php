<?php

use Webkul\Food\Repositories\ModifierGroupRepository;

use function Pest\Laravel\delete;
use function Pest\Laravel\get;

// ============================================================================
// Deletion
// ============================================================================

it('should delete an extras group only once no dish offers it', function () {
    $groups = app(ModifierGroupRepository::class);
    $dish = $this->createSimpleProduct();

    $dish->update(['type' => 'dish']);

    $data = [
        'name' => 'Mistaken group',
        'minimum' => 1,
        'maximum' => 1,
        'choices' => [['id' => 'mistaken', 'label' => 'Mistaken', 'active' => true, 'price' => 0]],
    ];

    $group = $groups->editAssignments(null, $data, [$dish->id => true]);

    $this->loginAsAdmin();

    delete(route('admin.catalog.food_modifiers.delete', $group->id))->assertSessionHasErrors('group');

    expect($groups->forDish($dish->id)->sole()->id)->toBe($group->id);

    $groups->editAssignments($group->id, $data, [$dish->id => false]);

    get(route('admin.catalog.food_modifiers.index', ['group' => $group->id]))
        ->assertOk()
        ->assertSee(route('admin.catalog.food_modifiers.delete', $group->id));

    delete(route('admin.catalog.food_modifiers.delete', $group->id))
        ->assertRedirect(route('admin.catalog.food_modifiers.index'));

    $this->assertDatabaseMissing('food_modifier_groups', ['id' => $group->id]);
    $this->assertDatabaseMissing('food_base_choices', ['group_id' => $group->id]);
});
