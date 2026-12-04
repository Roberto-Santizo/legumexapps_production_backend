<?php

namespace App\Http\Resources\Dashboards;

use App\Calculators\DashboardMetricsCalculator;
use App\Models\WeeklyPlan;
use App\Models\WeeklyPlanTask;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Collection;

/**
 * Summary of the finished tasks of a weekly plan.
 * Resource: array{weeklyPlan: WeeklyPlan, tasks: Collection<int, WeeklyPlanTask>}.
 */
class DashboardWeeklyFinishedTasksResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $calculator = new DashboardMetricsCalculator;
        /** @var WeeklyPlan $weeklyPlan */
        $weeklyPlan = $this->resource['weeklyPlan'];
        /** @var Collection<int, WeeklyPlanTask> $tasks */
        $tasks = $this->resource['tasks'];

        $plannedBoxes = (int) $tasks->sum('boxes');
        $producedBoxes = (int) $tasks->sum(fn (WeeklyPlanTask $task) => (int) ($task->produced_boxes ?? 0));
        $plannedHours = (float) $tasks->sum(fn (WeeklyPlanTask $task) => (float) $task->hours);
        $actualHours = (float) $tasks->sum(fn (WeeklyPlanTask $task) => $calculator->actualHours($task) ?? 0);

        return [
            'weekly_plan_id' => $weeklyPlan->id,
            'week' => $weeklyPlan->week,
            'year' => $weeklyPlan->year,
            'finished_tasks' => $tasks->count(),
            'planned_boxes' => $plannedBoxes,
            'produced_boxes' => $producedBoxes,
            'boxes_progress_pct' => $calculator->percentage($producedBoxes, $plannedBoxes),
            'produced_pallets' => round((float) $tasks->sum(fn (WeeklyPlanTask $task) => (float) ($task->produced_pallets ?? 0)), 2),
            'recorded_pounds' => round((float) $tasks->sum(fn (WeeklyPlanTask $task) => $calculator->recordedPounds($task)), 2),
            'waste_pounds' => round((float) $tasks->sum(fn (WeeklyPlanTask $task) => (float) ($task->waste_pounds ?? 0)), 2),
            'planned_hours' => round($plannedHours, 2),
            'actual_hours' => round($actualHours, 2),
            'hours_efficiency_pct' => $calculator->percentage($plannedHours, $actualHours),
            'timeout_hours' => round((float) $tasks->sum(fn (WeeklyPlanTask $task) => (float) ($task->timeouts_sum_duration_hours ?? 0)), 2),
            'by_day' => $tasks
                ->groupBy(fn (WeeklyPlanTask $task) => $task->operation_date?->format('Y-m-d'))
                ->map(fn (Collection $dayTasks, string $date) => [
                    'date' => $date,
                    'finished_tasks' => $dayTasks->count(),
                    'produced_boxes' => (int) $dayTasks->sum(fn (WeeklyPlanTask $task) => (int) ($task->produced_boxes ?? 0)),
                ])
                ->sortBy('date')
                ->values()
                ->all(),
            'tasks' => $tasks
                ->map(fn (WeeklyPlanTask $task) => $this->buildTask($task, $calculator))
                ->values()
                ->all(),
        ];
    }

    /**
     * Results of a single finished task.
     *
     * @return array<string, mixed>
     */
    private function buildTask(WeeklyPlanTask $task, DashboardMetricsCalculator $calculator): array
    {
        $actualHours = $calculator->actualHours($task);

        return [
            'id' => $task->id,
            'operation_date' => $task->operation_date?->format('Y-m-d'),
            'line_id' => $task->performance->line->id,
            'line_code' => $task->performance->line->code,
            'line_name' => $task->performance->line->name,
            'sku_code' => $task->performance->sku->code,
            'product_name' => $task->performance->sku->product_name,
            'client_name' => $task->performance->sku->client?->name,
            'boxes' => (int) $task->boxes,
            'produced_boxes' => (int) ($task->produced_boxes ?? 0),
            'boxes_progress_pct' => $calculator->percentage((int) ($task->produced_boxes ?? 0), (int) $task->boxes),
            'recorded_pounds' => round($calculator->recordedPounds($task), 2),
            'waste_pounds' => round((float) ($task->waste_pounds ?? 0), 2),
            'planned_hours' => round((float) $task->hours, 2),
            'actual_hours' => $actualHours === null ? null : round($actualHours, 2),
            'hours_efficiency_pct' => $actualHours === null ? null : $calculator->percentage((float) $task->hours, $actualHours),
            'timeout_hours' => round((float) ($task->timeouts_sum_duration_hours ?? 0), 2),
            'start_date' => $task->start_date ? Carbon::parse($task->start_date)->format('Y-m-d H:i:s') : null,
            'end_date' => $task->end_date ? Carbon::parse($task->end_date)->format('Y-m-d H:i:s') : null,
        ];
    }
}
