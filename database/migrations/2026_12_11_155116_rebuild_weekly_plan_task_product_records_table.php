<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Product records become children of a GRN record with a trimmed raw material; the existing records are discarded.
     */
    public function up(): void
    {
        Schema::dropIfExists('weekly_plan_task_product_records');

        Schema::create('weekly_plan_task_product_records', function (Blueprint $table) {
            $table->id();
            $table->foreignId('weekly_plan_task_grn_record_id')->constrained()->cascadeOnDelete();
            $table->foreignId('weekly_plan_task_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained();
            $table->foreignId('raw_material_id')->constrained()->restrictOnDelete();
            $table->float('trimmed_lbs')->nullable();
            $table->float('rejected_lbs')->nullable();
            $table->float('packed_lbs')->nullable();
            $table->float('recovery_pct')->nullable();
            $table->float('rejection_pct')->nullable();
            $table->json('extra_values')->nullable();
            $table->timestamps();

            $table->unique(['weekly_plan_task_grn_record_id', 'raw_material_id'], 'wpt_product_records_grn_raw_material_unique');
            $table->index('weekly_plan_task_id');
        });
    }

    /**
     * Restore the SPEC 11 structure, without data.
     */
    public function down(): void
    {
        Schema::dropIfExists('weekly_plan_task_product_records');

        Schema::create('weekly_plan_task_product_records', function (Blueprint $table) {
            $table->id();
            $table->foreignId('weekly_plan_task_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained();
            $table->string('raw_material', 150)->nullable();
            $table->float('raw_lbs')->nullable();
            $table->float('classified_lbs')->nullable();
            $table->float('trimmed_lbs')->nullable();
            $table->float('rejected_lbs')->nullable();
            $table->float('packed_lbs')->nullable();
            $table->float('recovery_pct')->nullable();
            $table->float('rejection_pct')->nullable();
            $table->string('observations', 500)->nullable();
            $table->json('extra_values')->nullable();
            $table->timestamps();

            $table->index('weekly_plan_task_id');
        });
    }
};
