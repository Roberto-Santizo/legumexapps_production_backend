<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const NEW_FIELDS = [
        ['key' => 'gross_weight', 'label' => 'Peso bruto', 'data_type' => 'number', 'depends_on' => null],
        ['key' => 'recipient_id', 'label' => 'Recipiente', 'data_type' => 'integer', 'depends_on' => null],
        ['key' => 'recipient_qty', 'label' => 'Cantidad de recipientes', 'data_type' => 'integer', 'depends_on' => null],
        ['key' => 'net_weight', 'label' => 'Peso neto', 'data_type' => 'number', 'depends_on' => ['gross_weight', 'recipient_id', 'recipient_qty']],
    ];

    private const REMOVED_FIELDS = [
        ['key' => 'trimmed_lbs', 'label' => 'Libras recortadas', 'data_type' => 'number', 'depends_on' => null],
        ['key' => 'rejected_lbs', 'label' => 'Rechazo', 'data_type' => 'number', 'depends_on' => null],
        ['key' => 'packed_lbs', 'label' => 'Empacado', 'data_type' => 'number', 'depends_on' => null],
        ['key' => 'recovery_pct', 'label' => '% Recuperación', 'data_type' => 'number', 'depends_on' => ['trimmed_lbs', 'applied_raw_lbs']],
        ['key' => 'rejection_pct', 'label' => '% Rechazo', 'data_type' => 'number', 'depends_on' => ['rejected_lbs', 'applied_raw_lbs']],
    ];

    /**
     * Product capture fields become a weighing: gross weight, recipient, quantity of recipients and the calculated
     * net weight. The trimmed, rejected and packed fields are removed with their line fields.
     */
    public function up(): void
    {
        DB::transaction(function (): void {
            $this->insertFields(self::NEW_FIELDS);
            $this->removeFields(array_column(self::REMOVED_FIELDS, 'key'));
        });
    }

    /**
     * Restore the previous product capture fields; line fields of the removed fields are not restored.
     */
    public function down(): void
    {
        DB::transaction(function (): void {
            $this->removeFields(array_column(self::NEW_FIELDS, 'key'));
            $this->insertFields(self::REMOVED_FIELDS);
        });
    }

    /**
     * @param  array<int, array{key: string, label: string, data_type: string, depends_on: array<int, string>|null}>  $fields
     */
    private function insertFields(array $fields): void
    {
        $now = now();

        foreach ($fields as $field) {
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
};
