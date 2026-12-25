<?php

namespace Webkul\Food\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Webkul\Food\Contracts\ModifierGroup as ModifierGroupContract;
use Webkul\Product\Models\ProductProxy;

class ModifierGroup extends Model implements ModifierGroupContract
{
    /**
     * The table dedicated to reusable food modifier groups.
     */
    protected $table = 'food_modifier_groups';

    /**
     * The group descriptor and reusable choice list.
     */
    protected $fillable = ['name', 'names', 'minimum', 'maximum', 'choices'];

    /**
     * Each choice holds its id, label, price and enabled state, and its label in other locales.
     */
    protected $casts = ['choices' => 'array', 'names' => 'array', 'minimum' => 'integer', 'maximum' => 'integer'];

    /**
     * Products this group is available on.
     */
    public function products(): BelongsToMany
    {
        return $this->belongsToMany(ProductProxy::modelClass(), 'food_product_modifiers', 'group_id', 'product_id');
    }
}
