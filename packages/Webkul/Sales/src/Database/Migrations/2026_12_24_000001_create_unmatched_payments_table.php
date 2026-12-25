<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('unmatched_payments', function (Blueprint $table) {
            $table->id();
            $table->string('payment_method', 100);
            $table->string('transaction_id');
            $table->unsignedInteger('cart_id')->nullable();
            $table->unsignedInteger('order_id')->nullable();
            $table->string('customer_email')->nullable();
            $table->decimal('amount', 12, 4)->nullable();
            $table->string('currency', 10)->nullable();
            $table->string('status', 20)->default('pending')->index();
            $table->timestamps();

            $table->unique(['payment_method', 'transaction_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('unmatched_payments');
    }
};
