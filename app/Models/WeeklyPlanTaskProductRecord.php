<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['weekly_plan_task_grn_record_id', 'weekly_plan_task_id', 'user_id', 'raw_material_id', 'gross_weight', 'recipient_id', 'recipient_qty', 'net_weight', 'extra_values'])]
class WeeklyPlanTaskProductRecord extends Model
{
    /**
     * Capture field keys stored in their own column; any other key goes to extra_values.
     */
    public const SYSTEM_KEYS = [
        'raw_material_id',
        'gross_weight',
        'recipient_id',
        'recipient_qty',
        'net_weight',
    ];

    protected $casts = [
        'extra_values' => 'array',
    ];

    public function grnRecord()
    {
        return $this->belongsTo(WeeklyPlanTaskGrnRecord::class, 'weekly_plan_task_grn_record_id');
    }

    public function task()
    {
        return $this->belongsTo(WeeklyPlanTask::class, 'weekly_plan_task_id');
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function rawMaterial()
    {
        return $this->belongsTo(RawMaterial::class);
    }

    public function recipient()
    {
        return $this->belongsTo(Recipient::class);
    }
}
