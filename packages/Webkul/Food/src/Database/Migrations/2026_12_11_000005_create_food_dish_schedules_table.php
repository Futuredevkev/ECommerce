<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Create weekly dish availability.
     */
    public function up(): void
    {
        Schema::create('food_dish_schedules', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('product_id')->unique();
            $table->foreign('product_id')->references('id')->on('products')->cascadeOnDelete();
            $table->json('windows');
            $table->timestamps();
        });
    }

    /**
     * Remove weekly dish availability.
     */
    public function down(): void
    {
        Schema::dropIfExists('food_dish_schedules');
    }
};
