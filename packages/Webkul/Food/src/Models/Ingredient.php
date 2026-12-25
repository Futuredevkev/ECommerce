<?php

namespace Webkul\Food\Models;

use Illuminate\Database\Eloquent\Model;
use Webkul\Food\Contracts\Ingredient as IngredientContract;

class Ingredient extends Model implements IngredientContract
{
    /**
     * Ingredients are shared; each channel keeps its own balance of them.
     */
    protected $table = 'food_ingredients';

    /**
     * Manage the label through the ingredient repository.
     */
    protected $fillable = ['name'];
}
