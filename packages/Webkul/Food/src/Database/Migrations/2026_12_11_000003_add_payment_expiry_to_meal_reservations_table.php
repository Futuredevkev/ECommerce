<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Index unpaid holds that need reconciliation with their payment gateway.
     */
    public function up(): void
    {
        Schema::table('meal_reservations', function (Blueprint $table) {
            $table->dateTime('payment_expires_at')->nullable();
            $table->index(['status', 'payment_expires_at']);
        });
    }

    /**
     * Remove payment reconciliation metadata.
     */
    public function down(): void
    {
        Schema::table('meal_reservations', function (Blueprint $table) {
            $table->dropIndex(['status', 'payment_expires_at']);
            $table->dropColumn('payment_expires_at');
        });
    }
};
