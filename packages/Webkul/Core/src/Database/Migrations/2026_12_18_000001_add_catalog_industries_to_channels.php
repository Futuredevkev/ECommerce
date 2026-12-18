<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Preserve manual catalog setup for existing channels.
     */
    public function up(): void
    {
        Schema::table('channels', function (Blueprint $table) {
            $table->json('catalog_industries')->nullable();
        });
    }

    /**
     * Remove profile preferences without deleting families or products.
     */
    public function down(): void
    {
        Schema::table('channels', function (Blueprint $table) {
            $table->dropColumn('catalog_industries');
        });
    }
};
