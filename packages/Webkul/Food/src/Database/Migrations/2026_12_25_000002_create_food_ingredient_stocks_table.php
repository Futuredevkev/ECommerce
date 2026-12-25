<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Keep one balance per channel, so a shared extra finds its ingredient in every channel selling the dish.
     */
    public function up(): void
    {
        Schema::create('food_ingredient_stocks', function (Blueprint $table) {
            $table->unsignedInteger('ingredient_id');
            $table->unsignedInteger('channel_id');
            $table->unsignedInteger('stock');
            $table->primary(['ingredient_id', 'channel_id']);
            $table->index(['channel_id', 'stock']);
            $table->foreign('ingredient_id')->references('id')->on('food_ingredients')->cascadeOnDelete();
            $table->foreign('channel_id')->references('id')->on('channels')->cascadeOnDelete();
        });

        DB::table('food_ingredient_stocks')->insertUsing(
            ['ingredient_id', 'channel_id', 'stock'],
            DB::table('food_ingredients')->whereIn('channel_id', DB::table('channels')->select('id'))->select('id', 'channel_id', 'stock'),
        );

        Schema::table('food_ingredients', function (Blueprint $table) {
            $table->dropIndex(['channel_id', 'stock']);
            $table->dropIndex(['channel_id', 'name']);
            $table->dropColumn(['channel_id', 'stock']);
            $table->index('name');
        });
    }

    /**
     * Return each ingredient to the first channel that holds a balance.
     */
    public function down(): void
    {
        Schema::table('food_ingredients', function (Blueprint $table) {
            $table->dropIndex(['name']);
            $table->unsignedInteger('channel_id')->nullable();
            $table->unsignedInteger('stock')->default(0);
            $table->index(['channel_id', 'stock']);
            $table->index(['channel_id', 'name']);
        });

        DB::table('food_ingredient_stocks')->orderBy('ingredient_id')->orderByDesc('channel_id')->each(
            fn ($balance) => DB::table('food_ingredients')->where('id', $balance->ingredient_id)->update([
                'channel_id' => $balance->channel_id,
                'stock' => $balance->stock,
            ]),
        );

        Schema::dropIfExists('food_ingredient_stocks');
    }
};
