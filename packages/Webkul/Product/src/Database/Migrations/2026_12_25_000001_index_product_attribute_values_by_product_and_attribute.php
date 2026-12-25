<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations. The new index also serves every lookup by product alone, so it replaces the old
     * one, which goes last because the foreign key always needs one of the two.
     */
    public function up(): void
    {
        if (! Schema::hasIndex('product_attribute_values', 'prod_attr_product_attribute_idx')) {
            Schema::table('product_attribute_values', function (Blueprint $table) {
                $table->index(['product_id', 'attribute_id'], 'prod_attr_product_attribute_idx');
            });
        }

        if (Schema::hasIndex('product_attribute_values', 'prod_attr_product_id_idx')) {
            Schema::table('product_attribute_values', function (Blueprint $table) {
                $table->dropIndex('prod_attr_product_id_idx');
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (! Schema::hasIndex('product_attribute_values', 'prod_attr_product_id_idx')) {
            Schema::table('product_attribute_values', function (Blueprint $table) {
                $table->index('product_id', 'prod_attr_product_id_idx');
            });
        }

        if (Schema::hasIndex('product_attribute_values', 'prod_attr_product_attribute_idx')) {
            Schema::table('product_attribute_values', function (Blueprint $table) {
                $table->dropIndex('prod_attr_product_attribute_idx');
            });
        }
    }
};
