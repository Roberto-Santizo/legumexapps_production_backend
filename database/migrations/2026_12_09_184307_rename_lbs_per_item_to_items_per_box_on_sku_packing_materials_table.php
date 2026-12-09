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
        Schema::table('sku_packing_materials', function (Blueprint $table) {
            $table->renameColumn('lbs_per_item', 'items_per_box');
        });

        Schema::table('sku_packing_materials', function (Blueprint $table) {
            $table->unsignedInteger('items_per_box')->change();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('sku_packing_materials', function (Blueprint $table) {
            $table->float('items_per_box')->change();
        });

        Schema::table('sku_packing_materials', function (Blueprint $table) {
            $table->renameColumn('items_per_box', 'lbs_per_item');
        });
    }
};
