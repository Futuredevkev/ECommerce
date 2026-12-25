<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Give each channel a row to serialize its bookings on, so they never lock the channel itself.
     */
    public function up(): void
    {
        Schema::create('meal_agendas', function (Blueprint $table) {
            $table->unsignedInteger('channel_id')->primary();
            $table->foreign('channel_id')->references('id')->on('channels')->cascadeOnDelete();
        });

        DB::table('meal_agendas')->insertUsing(['channel_id'], DB::table('channels')->select('id'));
    }

    /**
     * Drop the booking rows.
     */
    public function down(): void
    {
        Schema::dropIfExists('meal_agendas');
    }
};
