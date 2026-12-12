<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Identify blocks installed by the template library.
     */
    public function up(): void
    {
        Schema::table('theme_sections', function (Blueprint $table) {
            $table->boolean('template_managed')->default(false);
        });
    }

    /**
     * Remove template ownership metadata.
     */
    public function down(): void
    {
        Schema::table('theme_sections', function (Blueprint $table) {
            $table->dropColumn('template_managed');
        });
    }
};
