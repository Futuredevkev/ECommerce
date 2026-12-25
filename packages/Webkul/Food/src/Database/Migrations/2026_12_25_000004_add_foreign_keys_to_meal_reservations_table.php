<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Tie each reservation to its cart and channel, keeping the order's record when either is deleted.
     */
    public function up(): void
    {
        Schema::table('meal_reservations', function (Blueprint $table) {
            $table->unsignedInteger('channel_id')->nullable()->change();
        });

        foreach (['cart_id' => 'cart', 'channel_id' => 'channels'] as $column => $parent) {
            DB::table('meal_reservations')
                ->whereNotNull($column)
                ->whereNotIn($column, DB::table($parent)->select('id'))
                ->update([$column => null]);
        }

        Schema::table('meal_reservations', function (Blueprint $table) {
            $table->foreign('cart_id')->references('id')->on('cart')->nullOnDelete();
            $table->foreign('channel_id')->references('id')->on('channels')->nullOnDelete();
        });
    }

    /**
     * Drop the constraints; the channel stays optional, since a deleted one cannot be recovered.
     */
    public function down(): void
    {
        Schema::table('meal_reservations', function (Blueprint $table) {
            $table->dropForeign(['cart_id']);
            $table->dropForeign(['channel_id']);
        });
    }
};
