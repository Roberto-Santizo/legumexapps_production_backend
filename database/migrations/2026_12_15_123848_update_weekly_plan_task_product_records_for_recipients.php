<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const REMOVED_COLUMNS = ['trimmed_lbs', 'rejected_lbs', 'packed_lbs', 'recovery_pct', 'rejection_pct'];

    /**
     * Products become weighings: gross weight minus the tare of their recipients gives the net weight. A raw material
     * can be registered several times per GRN; the trimmed pounds of existing products are kept as their net weight.
     */
    public function up(): void
    {
        Schema::table('weekly_plan_task_product_records', function (Blueprint $table) {
            $table->dropUnique('wpt_product_records_grn_raw_material_unique');
            $table->index('weekly_plan_task_grn_record_id');
            $table->foreignId('recipient_id')->nullable()->after('raw_material_id')->constrained()->restrictOnDelete();
            $table->float('gross_weight')->nullable()->after('raw_material_id');
            $table->unsignedInteger('recipient_qty')->nullable()->after('recipient_id');
            $table->float('net_weight')->nullable()->after('recipient_qty');
        });

        DB::table('weekly_plan_task_product_records')->update([
            'gross_weight' => DB::raw('trimmed_lbs'),
            'net_weight' => DB::raw('trimmed_lbs'),
        ]);

        Schema::table('weekly_plan_task_product_records', function (Blueprint $table) {
            $table->dropColumn(self::REMOVED_COLUMNS);
        });
    }

    /**
     * Restore the trimmed pounds from the net weight; the other removed values are not restored.
     */
    public function down(): void
    {
        Schema::table('weekly_plan_task_product_records', function (Blueprint $table) {
            $table->float('trimmed_lbs')->nullable();
            $table->float('rejected_lbs')->nullable();
            $table->float('packed_lbs')->nullable();
            $table->float('recovery_pct')->nullable();
            $table->float('rejection_pct')->nullable();
        });

        DB::table('weekly_plan_task_product_records')->update(['trimmed_lbs' => DB::raw('net_weight')]);

        Schema::table('weekly_plan_task_product_records', function (Blueprint $table) {
            $table->dropConstrainedForeignId('recipient_id');
            $table->dropColumn(['gross_weight', 'recipient_qty', 'net_weight']);
            $table->dropIndex(['weekly_plan_task_grn_record_id']);
            $table->unique(['weekly_plan_task_grn_record_id', 'raw_material_id'], 'wpt_product_records_grn_raw_material_unique');
        });
    }
};
