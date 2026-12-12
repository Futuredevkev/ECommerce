<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Add order reservation records with portable indexes for capacity checks.
     */
    public function up(): void
    {
        Schema::create('meal_reservations', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('order_id')->unique();
            $table->foreign('order_id')->references('id')->on('orders')->cascadeOnDelete();
            $table->unsignedInteger('cart_id')->nullable()->unique();
            $table->unsignedInteger('channel_id');
            $table->dateTime('slot_at');
            $table->string('mode', 12);
            $table->string('status', 12);
            $table->timestamps();

            $table->index(['channel_id', 'slot_at', 'status']);
        });
    }

    /**
     * Drop the optional fulfillment records.
     */
    public function down(): void
    {
        Schema::dropIfExists('meal_reservations');
    }
};
