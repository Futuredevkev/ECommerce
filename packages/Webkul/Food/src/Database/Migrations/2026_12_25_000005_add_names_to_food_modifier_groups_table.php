<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Hold the group's name in each locale; the names of its extras are kept with them.
     */
    public function up(): void
    {
        Schema::table('food_modifier_groups', function (Blueprint $table) {
            $table->json('names')->nullable();
        });
    }

    /**
     * Go back to a single name.
     */
    public function down(): void
    {
        Schema::table('food_modifier_groups', function (Blueprint $table) {
            $table->dropColumn('names');
        });
    }
};
