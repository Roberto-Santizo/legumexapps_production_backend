<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The record time now comes from created_at: drop the "Hora" capture field, its line fields and the columns.
     */
    public function up(): void
    {
        DB::transaction(function (): void {
            $captureFieldIds = DB::table('capture_fields')->where('key', 'recorded_at')->pluck('id');

            DB::table('line_fields')->whereIn('capture_field_id', $captureFieldIds)->delete();
            DB::table('capture_fields')->whereIn('id', $captureFieldIds)->delete();
        });

        Schema::table('weekly_plan_task_performance_records', function (Blueprint $table) {
            $table->dropColumn('recorded_at');
        });

        Schema::table('weekly_plan_task_lot_records', function (Blueprint $table) {
            $table->dropColumn('recorded_at');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('weekly_plan_task_performance_records', function (Blueprint $table) {
            $table->time('recorded_at')->nullable()->after('lot');
        });

        Schema::table('weekly_plan_task_lot_records', function (Blueprint $table) {
            $table->time('recorded_at')->nullable()->after('lot');
        });
    }
};
