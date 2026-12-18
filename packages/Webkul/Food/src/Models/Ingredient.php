<?php

namespace Webkul\Food\Models;

use Illuminate\Database\Eloquent\Model;
use Webkul\Food\Contracts\Ingredient as IngredientContract;

class Ingredient extends Model implements IngredientContract
{
    /**
     * Record shared ingredient quantities in whole portions.
     */
    protected $table = 'food_ingredients';

    /**
     * Manage the label and portion count through the ingredient repository.
     */
    protected $fillable = ['name', 'stock', 'channel_id'];

    /**
     * Assign new balances to the active store unless explicitly managed elsewhere.
     */
    protected static function booted(): void
    {
        static::creating(function ($ingredient) {
            $ingredient->channel_id ??= core()->getCurrentChannel()->id;
        });
    }

    /**
     * Keep portion arithmetic integral across database drivers.
     */
    protected $casts = ['stock' => 'integer'];
}
