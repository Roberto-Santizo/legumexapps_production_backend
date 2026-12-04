<?php

namespace App\Calculators;

use App\Models\WeeklyPlanTask;
use Carbon\Carbon;
use Carbon\CarbonInterface;

class DashboardMetricsCalculator
{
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
     * Hours elapsed from a start date until now; null when there is no start date.
     */
    public function elapsedHours(CarbonInterface|string|null $startDate): ?float
    {
        if (! $startDate) {
            return null;
        }

        return round(max(0, Carbon::parse($startDate)->diffInMinutes(now()) / 60), 2);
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
