<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Create a shared stock pool for the ingredients used in food extras.
     */
    public function up(): void
    {
        Schema::create('food_ingredients', function (Blueprint $table) {
            $table->increments('id');
            $table->string('name', 120);
            $table->unsignedInteger('stock');
            $table->timestamps();
        });
    }

    /**
     * Drop the optional ingredient stock pool.
     */
    public function down(): void
    {
        Schema::dropIfExists('food_ingredients');
    }
};
