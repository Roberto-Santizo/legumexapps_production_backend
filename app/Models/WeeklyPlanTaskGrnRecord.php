<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['weekly_plan_task_id', 'user_id', 'entry_date', 'grn', 'intake_lbs', 'applied_raw_lbs', 'grn_balance', 'trimmed_lbs', 'rejected_lbs', 'packed_lbs', 'recovery_pct', 'rejection_pct', 'observations'])]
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

    public const LEVEL_HEADER = 'header';

    public const LEVEL_ITEM = 'item';

    protected $casts = [
        'entry_date' => 'date',
    ];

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

    public function products()
    {
        return $this->hasMany(WeeklyPlanTaskProductRecord::class);
    }
}
