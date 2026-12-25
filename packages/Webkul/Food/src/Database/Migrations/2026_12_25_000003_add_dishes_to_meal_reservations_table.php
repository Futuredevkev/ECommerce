<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Keep how many dishes each reservation asks the kitchen for.
     */
    public function up(): void
    {
        Schema::table('meal_reservations', function (Blueprint $table) {
            $table->unsignedInteger('dishes')->default(0);
        });

        DB::table('meal_reservations')->update([
            'dishes' => DB::table('order_items')
                ->whereColumn('order_items.order_id', 'meal_reservations.order_id')
                ->where('order_items.type', 'dish')
                ->selectRaw('coalesce(sum(qty_ordered), 0)'),
        ]);
    }

    /**
     * Go back to counting orders only.
     */
    public function down(): void
    {
        Schema::table('meal_reservations', function (Blueprint $table) {
            $table->dropColumn('dishes');
        });
    }
};
