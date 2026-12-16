<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const NEW_FIELDS = [
        ['key' => 'entry_date', 'label' => 'Fecha de ingreso', 'data_type' => 'date', 'depends_on' => null],
        ['key' => 'grn', 'label' => 'GRN', 'data_type' => 'text', 'depends_on' => null],
        ['key' => 'intake_lbs', 'label' => 'Peso en libras al ingreso', 'data_type' => 'number', 'depends_on' => null],
        ['key' => 'applied_raw_lbs', 'label' => 'MP aplicada', 'data_type' => 'number', 'depends_on' => null],
        ['key' => 'grn_balance', 'label' => 'Saldo', 'data_type' => 'number', 'depends_on' => ['intake_lbs', 'applied_raw_lbs']],
        ['key' => 'raw_material_id', 'label' => 'Materia prima', 'data_type' => 'integer', 'depends_on' => null],
    ];

    private const REMOVED_KEYS = ['raw_material', 'raw_lbs', 'classified_lbs'];

    /**
     * Product capture fields move to the GRN model: add the GRN and raw material fields, drop the old raw material
     * fields with their line fields and compute the percentages against the applied raw material.
     */
    public function up(): void
    {
        DB::transaction(function (): void {
            $now = now();

            foreach (self::NEW_FIELDS as $field) {
                DB::table('capture_fields')->updateOrInsert(
                    ['capture_type' => 'product', 'key' => $field['key']],
                    [
                        'label' => $field['label'],
                        'data_type' => $field['data_type'],
                        'is_system' => true,
                        'is_calculated' => $field['depends_on'] !== null,
                        'depends_on' => $field['depends_on'] !== null ? json_encode($field['depends_on']) : null,
                        'options' => null,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]
                );
            }

            $this->removeFields(self::REMOVED_KEYS);

            $this->setDependsOn('recovery_pct', ['trimmed_lbs', 'applied_raw_lbs']);
            $this->setDependsOn('rejection_pct', ['rejected_lbs', 'applied_raw_lbs']);
        });
    }

    /**
     * Restore the SPEC 11 product capture fields; line fields of the removed fields are not restored.
     */
    public function down(): void
    {
        DB::transaction(function (): void {
            $now = now();

            $this->removeFields(array_column(self::NEW_FIELDS, 'key'));

            foreach ([
                ['key' => 'raw_material', 'label' => 'Materia prima', 'data_type' => 'text'],
                ['key' => 'raw_lbs', 'label' => 'Libras materia prima', 'data_type' => 'number'],
                ['key' => 'classified_lbs', 'label' => 'Libras clasificadas', 'data_type' => 'number'],
            ] as $field) {
                DB::table('capture_fields')->updateOrInsert(
                    ['capture_type' => 'product', 'key' => $field['key']],
                    [
                        'label' => $field['label'],
                        'data_type' => $field['data_type'],
                        'is_system' => true,
                        'is_calculated' => false,
                        'depends_on' => null,
                        'options' => null,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]
                );
            }

            $this->setDependsOn('recovery_pct', ['trimmed_lbs', 'raw_lbs']);
            $this->setDependsOn('rejection_pct', ['rejected_lbs', 'raw_lbs']);
        });
    }

    /**
     * @param  array<int, string>  $keys
     */
    private function removeFields(array $keys): void
    {
        $captureFieldIds = DB::table('capture_fields')
            ->where('capture_type', 'product')
            ->whereIn('key', $keys)
            ->pluck('id');

        DB::table('line_fields')->whereIn('capture_field_id', $captureFieldIds)->delete();
        DB::table('capture_fields')->whereIn('id', $captureFieldIds)->delete();
    }

    /**
     * @param  array<int, string>  $dependsOn
     */
    private function setDependsOn(string $key, array $dependsOn): void
    {
        DB::table('capture_fields')
            ->where('capture_type', 'product')
            ->where('key', $key)
            ->update(['depends_on' => json_encode($dependsOn), 'updated_at' => now()]);
    }
};
