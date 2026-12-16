<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A GRN is closed once its applied raw material and rejected pounds are captured.
     */
    public function up(): void
    {
        Schema::table('weekly_plan_task_grn_records', function (Blueprint $table) {
            $table->timestamp('closed_at')->nullable()->after('observations');
            $table->foreignId('closed_by')->nullable()->after('closed_at')->constrained('users')->nullOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('weekly_plan_task_grn_records', function (Blueprint $table) {
            $table->dropConstrainedForeignId('closed_by');
            $table->dropColumn('closed_at');
        });
    }
};
