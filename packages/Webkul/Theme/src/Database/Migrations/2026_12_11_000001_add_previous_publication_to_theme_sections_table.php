<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Keep the prior published options for each changed section.
     */
    public function up(): void
    {
        Schema::table('theme_sections', function (Blueprint $table) {
            $table->json('previous_publication')->nullable();
            $table->string('removal', 12)->nullable();
        });
    }

    /**
     * Remove the saved publication.
     */
    public function down(): void
    {
        Schema::table('theme_sections', function (Blueprint $table) {
            $table->dropColumn(['previous_publication', 'removal']);
        });
    }
};
