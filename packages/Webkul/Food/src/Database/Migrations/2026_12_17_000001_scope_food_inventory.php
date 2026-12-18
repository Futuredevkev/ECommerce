<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Preserve each balance once and index reusable option labels for remote searches.
     */
    public function up(): void
    {
        Schema::table('food_ingredients', function (Blueprint $table) {
            $table->unsignedInteger('channel_id')->nullable();
            $table->index(['channel_id', 'stock']);
            $table->index(['channel_id', 'name']);
        });

        $channels = DB::table('product_channels')->join('products', 'products.id', '=', 'product_id')
            ->where('products.type', 'dish')->distinct()->limit(2)->pluck('channel_id');
        DB::table('food_ingredients')->update(['channel_id' => $channels->count() === 1 ? $channels->first() : DB::table('channels')->min('id')]);

        Schema::create('food_base_choices', function (Blueprint $table) {
            $table->string('id', 64)->primary();
            $table->unsignedInteger('group_id')->index();
            $table->string('label', 255)->index();
        });

        DB::table('food_modifier_groups')->chunkById(100, function ($groups) {
            foreach ($groups as $group) {
                foreach (json_decode($group->choices, true, flags: JSON_THROW_ON_ERROR) as $choice) {
                    if (empty($choice['requires_choice'])) {
                        DB::table('food_base_choices')->insert(['id' => $choice['id'], 'group_id' => $group->id, 'label' => $group->name.' · '.$choice['label']]);
                    }
                }
            }
        });
    }

    /**
     * Remove derived search data and channel ownership without deleting balances.
     */
    public function down(): void
    {
        Schema::dropIfExists('food_base_choices');
        Schema::table('food_ingredients', function (Blueprint $table) {
            $table->dropIndex(['channel_id', 'stock']);
            $table->dropIndex(['channel_id', 'name']);
            $table->dropColumn('channel_id');
        });
    }
};
