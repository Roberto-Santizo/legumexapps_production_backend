<?php

namespace App\Calculators;

use App\Models\WeeklyPlanTask;
use Carbon\Carbon;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;

class DashboardMetricsCalculator
{
    /**
     * Keys of the reduced metric set used by grouped rows (clients, SKUs, days).
     *
     * @var array<int, string>
     */
    public const PRODUCTION_KEYS = [
        'tasks_count',
        'finished_tasks',
        'planned_boxes',
        'produced_boxes',
        'boxes_progress_pct',
        'planned_pounds',
        'recorded_pounds',
        'pounds_progress_pct',
    ];

    /**
     * Production totals of a set of tasks loaded with performance.sku and the record/timeout sums.
     *
     * @param  Collection<int, WeeklyPlanTask>  $tasks
     * @return array{tasks_count: int, finished_tasks: int, in_progress_tasks: int, planned_boxes: int, produced_boxes: int, boxes_progress_pct: ?float, planned_pallets: float, produced_pallets: float, planned_pounds: float, recorded_pounds: float, pounds_progress_pct: ?float, waste_pounds: float, planned_hours: float, finished_planned_hours: float, actual_hours: float, hours_efficiency_pct: ?float, timeout_hours: float}
     */
    public function totals(Collection $tasks): array
    {
        $finishedTasks = $tasks->where('status', WeeklyPlanTask::STATUS_FINISHED);

        $plannedBoxes = (int) $tasks->sum('boxes');
        $producedBoxes = (int) $tasks->sum(fn (WeeklyPlanTask $task) => (int) ($task->produced_boxes ?? 0));
        $plannedPounds = (float) $tasks->sum(fn (WeeklyPlanTask $task) => $this->plannedPounds($task));
        $recordedPounds = (float) $tasks->sum(fn (WeeklyPlanTask $task) => $this->recordedPounds($task));
        $finishedPlannedHours = (float) $finishedTasks->sum(fn (WeeklyPlanTask $task) => (float) $task->hours);
        $actualHours = (float) $finishedTasks->sum(fn (WeeklyPlanTask $task) => $this->actualHours($task) ?? 0);

        return [
            'tasks_count' => $tasks->count(),
            'finished_tasks' => $finishedTasks->count(),
            'in_progress_tasks' => $tasks->where('status', WeeklyPlanTask::STATUS_IN_PROGRESS)->count(),
            'planned_boxes' => $plannedBoxes,
            'produced_boxes' => $producedBoxes,
            'boxes_progress_pct' => $this->percentage($producedBoxes, $plannedBoxes),
            'planned_pallets' => round((float) $tasks->sum(fn (WeeklyPlanTask $task) => (float) $task->pallets), 2),
            'produced_pallets' => round((float) $tasks->sum(fn (WeeklyPlanTask $task) => (float) ($task->produced_pallets ?? 0)), 2),
            'planned_pounds' => round($plannedPounds, 2),
            'recorded_pounds' => round($recordedPounds, 2),
            'pounds_progress_pct' => $this->percentage($recordedPounds, $plannedPounds),
            'waste_pounds' => round((float) $tasks->sum(fn (WeeklyPlanTask $task) => (float) ($task->waste_pounds ?? 0)), 2),
            'planned_hours' => round((float) $tasks->sum(fn (WeeklyPlanTask $task) => (float) $task->hours), 2),
            'finished_planned_hours' => round($finishedPlannedHours, 2),
            'actual_hours' => round($actualHours, 2),
            'hours_efficiency_pct' => $this->percentage($finishedPlannedHours, $actualHours),
            'timeout_hours' => round((float) $tasks->sum(fn (WeeklyPlanTask $task) => (float) ($task->timeouts_sum_duration_hours ?? 0)), 2),
        ];
    }

    /**
     * Reduced production totals for grouped rows.
     *
     * @param  Collection<int, WeeklyPlanTask>  $tasks
     * @return array<string, int|float|null>
     */
    public function productionTotals(Collection $tasks): array
    {
        return Arr::only($this->totals($tasks), self::PRODUCTION_KEYS);
    }

    /**
     * Planned pounds of a task: boxes × SKU presentation.
     */
    public function plannedPounds(WeeklyPlanTask $task): float
    {
        return (float) $task->boxes * (float) ($task->performance?->sku?->presentation ?? 0);
    }

    /**
     * Recorded pounds of a task: pallet net weight plus lot and product trimmed pounds.
     */
    public function recordedPounds(WeeklyPlanTask $task): float
    {
        return (float) ($task->performance_records_sum_net_weight ?? 0)
            + (float) ($task->lot_records_sum_trimmed_lbs ?? 0)
            + (float) ($task->product_records_sum_trimmed_lbs ?? 0);
    }

    /**
     * Hours between the start and end of a task; null when it has not started or finished.
     */
    public function actualHours(WeeklyPlanTask $task): ?float
    {
        if (! $task->start_date || ! $task->end_date) {
            return null;
        }

        return max(0, Carbon::parse($task->start_date)->diffInMinutes(Carbon::parse($task->end_date)) / 60);
    }

    /**
     * Rounded percentage of a value over a total; null when the total is zero.
     */
    public function percentage(float|int $value, float|int $total): ?float
    {
        if ((float) $total == 0.0) {
            return null;
        }

        return round($value / $total * 100, 2);
    }
}
