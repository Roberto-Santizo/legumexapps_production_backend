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
        Schema::create('weekly_plan_task_grn_records', function (Blueprint $table) {
            $table->id();
            $table->foreignId('weekly_plan_task_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained();
            $table->date('entry_date')->nullable();
            $table->string('grn', 50)->nullable();
            $table->float('intake_lbs')->nullable();
            $table->float('applied_raw_lbs')->nullable();
            $table->float('grn_balance')->nullable();
            $table->float('trimmed_lbs')->nullable();
            $table->float('rejected_lbs')->nullable();
            $table->float('packed_lbs')->nullable();
            $table->float('recovery_pct')->nullable();
            $table->float('rejection_pct')->nullable();
            $table->string('observations', 500)->nullable();
            $table->timestamps();

            $table->unique(['weekly_plan_task_id', 'grn']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('weekly_plan_task_grn_records');
    }
};
