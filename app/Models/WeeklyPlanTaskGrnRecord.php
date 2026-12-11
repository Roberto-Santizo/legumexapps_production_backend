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

    protected $casts = [
        'entry_date' => 'date',
    ];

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
