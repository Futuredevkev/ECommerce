<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Create reusable modifiers and their dish assignments.
     */
    public function up(): void
    {
        Schema::create('food_modifier_groups', function (Blueprint $table) {
            $table->increments('id');
            $table->string('name', 120);
            $table->unsignedSmallInteger('minimum');
            $table->unsignedSmallInteger('maximum');
            $table->json('choices');
            $table->timestamps();
        });

        Schema::create('food_product_modifiers', function (Blueprint $table) {
            $table->unsignedInteger('group_id');
            $table->unsignedInteger('product_id');
            $table->primary(['group_id', 'product_id']);
            $table->index('product_id');
            $table->foreign('group_id')->references('id')->on('food_modifier_groups')->cascadeOnDelete();
            $table->foreign('product_id')->references('id')->on('products')->cascadeOnDelete();
        });
    }

    /**
     * Remove group assignments before removing their associated groups.
     */
    public function down(): void
    {
        Schema::dropIfExists('food_product_modifiers');
        Schema::dropIfExists('food_modifier_groups');
    }
};
