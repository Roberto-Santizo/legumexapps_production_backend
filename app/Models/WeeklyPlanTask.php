<?php

namespace App\Models;

use App\Observers\WeeklyPlanTaskObserver;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Model;

#[ObservedBy(WeeklyPlanTaskObserver::class)]
#[Fillable(['boxes', 'produced_boxes', 'pallets', 'produced_pallets', 'hours', 'weighed_pounds', 'waste_pounds', 'destination', 'operation_date', 'start_date', 'end_date', 'weekly_plan_id', 'line_sku_id', 'status', 'created_by'])]
class WeeklyPlanTask extends Model
{
    public const LOGGED_FIELDS = ['boxes', 'operation_date', 'line_sku_id'];

    public const STATUS_PENDING_PACKING_MATERIAL = 1;

    public const STATUS_PENDING_ASSIGNMENTS = 2;

    public const STATUS_READY = 3;

    public const STATUS_IN_PROGRESS = 4;

    public const STATUS_FINISHED = 5;

    /**
     * Human readable label of each task status.
     *
     * @var array<int, string>
     */
    public const STATUS_LABELS = [
        self::STATUS_PENDING_PACKING_MATERIAL => 'Pendiente Entrega Material de Empaque',
        self::STATUS_PENDING_ASSIGNMENTS => 'Lista para confirmación de asignaciónes',
        self::STATUS_READY => 'Lista para ejecución',
        self::STATUS_IN_PROGRESS => 'En Progreso',
        self::STATUS_FINISHED => 'Finalizada',
    ];

    protected $casts = [
        'operation_date' => 'datetime',
    ];

    public function performance()
    {
        return $this->belongsTo(LineSku::class, 'line_sku_id', 'id');
    }

    public function weeklyPlan()
    {
        return $this->belongsTo(WeeklyPlan::class);
    }

    public function createdBy()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function logs()
    {
        return $this->hasMany(WeeklyPlanTaskLog::class);
    }

    public function observations()
    {
        return $this->hasMany(WeeklyPlanTaskObservation::class);
    }

    public function employees()
    {
        return $this->hasMany(WeeklyPlanTaskEmployee::class);
    }

    public function performanceRecords()
    {
        return $this->hasMany(WeeklyPlanTaskPerformanceRecord::class);
    }

    public function lotRecords()
    {
        return $this->hasMany(WeeklyPlanTaskLotRecord::class);
    }

    public function grnRecords()
    {
        return $this->hasMany(WeeklyPlanTaskGrnRecord::class);
    }

    public function productRecords()
    {
        return $this->hasMany(WeeklyPlanTaskProductRecord::class);
    }

    public function timeouts()
    {
        return $this->hasMany(WeeklyPlanTaskTimeout::class);
    }

    public function packingMaterialTransactions()
    {
        return $this->hasMany(PackingMaterialTransaction::class);
    }

    public function openTimeout()
    {
        return $this->hasOne(WeeklyPlanTaskTimeout::class)->whereNull('end_date');
    }
}
