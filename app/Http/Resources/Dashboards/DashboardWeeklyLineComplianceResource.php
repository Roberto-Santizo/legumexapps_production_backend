<?php

namespace App\Http\Resources\Dashboards;

use App\Calculators\DashboardMetricsCalculator;
use App\Models\WeeklyPlan;
use App\Models\WeeklyPlanTask;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Collection;

/**
 * Scheduled vs finished tasks of a weekly plan, per line.
 * Resource: array{weeklyPlan: WeeklyPlan, tasks: Collection<int, WeeklyPlanTask>}.
 */
class DashboardWeeklyLineComplianceResource extends JsonResource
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

        return [
            'weekly_plan_id' => $weeklyPlan->id,
            'week' => $weeklyPlan->week,
            'year' => $weeklyPlan->year,
            ...$this->compliance($tasks, $calculator),
            'lines' => $tasks
                ->groupBy(fn (WeeklyPlanTask $task) => $task->performance->line->id)
                ->map(function (Collection $lineTasks) use ($calculator) {
                    $line = $lineTasks->first()->performance->line;

                    return [
                        'line_id' => $line->id,
                        'line_code' => $line->code,
                        'line_name' => $line->name,
                        ...$this->compliance($lineTasks, $calculator),
                    ];
                })
                ->sortBy('line_code')
                ->values()
                ->all(),
        ];
    }

    /**
     * Scheduled vs finished metrics of a group of tasks.
     *
     * @param  Collection<int, WeeklyPlanTask>  $tasks
     * @return array{scheduled_tasks: int, finished_tasks: int, in_progress_tasks: int, pending_tasks: int, tasks_compliance_pct: ?float, scheduled_boxes: int, finished_boxes: int, boxes_compliance_pct: ?float}
     */
    private function compliance(Collection $tasks, DashboardMetricsCalculator $calculator): array
    {
        $finishedTasks = $tasks->where('status', WeeklyPlanTask::STATUS_FINISHED);
        $inProgressCount = $tasks->where('status', WeeklyPlanTask::STATUS_IN_PROGRESS)->count();
        $scheduledBoxes = (int) $tasks->sum('boxes');
        $finishedBoxes = (int) $finishedTasks->sum(fn (WeeklyPlanTask $task) => (int) ($task->produced_boxes ?? 0));

        return [
            'scheduled_tasks' => $tasks->count(),
            'finished_tasks' => $finishedTasks->count(),
            'in_progress_tasks' => $inProgressCount,
            'pending_tasks' => $tasks->count() - $finishedTasks->count() - $inProgressCount,
            'tasks_compliance_pct' => $calculator->percentage($finishedTasks->count(), $tasks->count()),
            'scheduled_boxes' => $scheduledBoxes,
            'finished_boxes' => $finishedBoxes,
            'boxes_compliance_pct' => $calculator->percentage($finishedBoxes, $scheduledBoxes),
        ];
    }
}
