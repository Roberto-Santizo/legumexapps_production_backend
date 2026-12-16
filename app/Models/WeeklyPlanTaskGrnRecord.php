<?php

namespace App\Models;

use App\Enums\CaptureFieldDataType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['weekly_plan_task_id', 'user_id', 'entry_date', 'grn', 'intake_lbs', 'applied_raw_lbs', 'grn_balance', 'trimmed_lbs', 'rejected_lbs', 'packed_lbs', 'recovery_pct', 'rejection_pct', 'observations', 'closed_at', 'closed_by'])]
class WeeklyPlanTaskGrnRecord extends Model
{
    /**
     * Capture field keys captured at GRN level (header) of a product line; any other key belongs to its products.
     */
    public const SYSTEM_KEYS = [
        'entry_date',
        'grn',
        'intake_lbs',
        'applied_raw_lbs',
        'grn_balance',
        'observations',
    ];

    /**
     * Fixed GRN (header) fields of a product line, in display order. They are part of the model and do not depend on
     * the line configuration; grn_balance is calculated by the backend.
     *
     * @var array<string, array{label: string, data_type: CaptureFieldDataType, is_calculated: bool}>
     */
    public const HEADER_FIELDS = [
        'entry_date' => ['label' => 'Fecha de ingreso', 'data_type' => CaptureFieldDataType::Date, 'is_calculated' => false],
        'grn' => ['label' => 'GRN', 'data_type' => CaptureFieldDataType::Text, 'is_calculated' => false],
        'intake_lbs' => ['label' => 'Peso en libras al ingreso', 'data_type' => CaptureFieldDataType::Number, 'is_calculated' => false],
        'applied_raw_lbs' => ['label' => 'MP aplicada', 'data_type' => CaptureFieldDataType::Number, 'is_calculated' => false],
        'grn_balance' => ['label' => 'Saldo', 'data_type' => CaptureFieldDataType::Number, 'is_calculated' => true],
        'observations' => ['label' => 'Observaciones', 'data_type' => CaptureFieldDataType::Text, 'is_calculated' => false],
    ];

    /**
     * Fields captured when the GRN is closed; after closing they can only be edited with the
     * weekly-plan-task-grn-records.update permission.
     */
    public const CLOSING_KEYS = [
        'applied_raw_lbs',
        'rejected_lbs',
    ];

    public const LEVEL_HEADER = 'header';

    public const LEVEL_ITEM = 'item';

    protected $casts = [
        'entry_date' => 'date',
        'closed_at' => 'datetime',
    ];

    public function isClosed(): bool
    {
        return $this->closed_at !== null;
    }

    /**
     * Level of a capture field key in a product line: header (GRN) or item (product, custom fields included).
     */
    public static function captureLevel(string $key): string
    {
        return in_array($key, self::SYSTEM_KEYS, true) ? self::LEVEL_HEADER : self::LEVEL_ITEM;
    }

    public function task()
    {
        return $this->belongsTo(WeeklyPlanTask::class, 'weekly_plan_task_id');
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function closedBy()
    {
        return $this->belongsTo(User::class, 'closed_by');
    }

    public function products()
    {
        return $this->hasMany(WeeklyPlanTaskProductRecord::class);
    }
}
