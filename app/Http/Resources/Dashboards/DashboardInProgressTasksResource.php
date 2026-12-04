<?php

namespace App\Http\Resources\Dashboards;

use App\Calculators\DashboardMetricsCalculator;
use App\Models\WeeklyPlanTask;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Collection;

/**
 * Summary of every task in progress. Resource: Collection<int, WeeklyPlanTask>.
 */
class DashboardInProgressTasksResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $calculator = new DashboardMetricsCalculator;
        /** @var Collection<int, WeeklyPlanTask> $tasks */
        $tasks = $this->resource;

        $plannedPounds = (float) $tasks->sum(fn (WeeklyPlanTask $task) => $calculator->plannedPounds($task));
        $recordedPounds = (float) $tasks->sum(fn (WeeklyPlanTask $task) => $calculator->recordedPounds($task));

        return [
            'tasks_count' => $tasks->count(),
            'lines_count' => $tasks->pluck('performance.line_id')->unique()->count(),
            'open_timeouts_count' => $tasks->filter(fn (WeeklyPlanTask $task) => $task->openTimeout !== null)->count(),
            'planned_boxes' => (int) $tasks->sum('boxes'),
            'planned_hours' => round((float) $tasks->sum(fn (WeeklyPlanTask $task) => (float) $task->hours), 2),
            'planned_pounds' => round($plannedPounds, 2),
            'recorded_pounds' => round($recordedPounds, 2),
            'pounds_progress_pct' => $calculator->percentage($recordedPounds, $plannedPounds),
            'tasks' => $tasks
                ->map(fn (WeeklyPlanTask $task) => $this->buildTask($task, $calculator))
                ->sortBy('line_code')
                ->values()
                ->all(),
        ];
    }

    /**
     * Progress of a single task in progress.
     *
     * @return array<string, mixed>
     */
    private function buildTask(WeeklyPlanTask $task, DashboardMetricsCalculator $calculator): array
    {
        $plannedPounds = $calculator->plannedPounds($task);
        $recordedPounds = $calculator->recordedPounds($task);
        $elapsedHours = $calculator->elapsedHours($task->start_date);
        $openTimeout = $task->openTimeout;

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
            'planned_hours' => round((float) $task->hours, 2),
            'start_date' => $task->start_date ? Carbon::parse($task->start_date)->format('Y-m-d H:i:s') : null,
            'elapsed_hours' => $elapsedHours,
            'hours_progress_pct' => $elapsedHours === null ? null : $calculator->percentage($elapsedHours, (float) $task->hours),
            'planned_pounds' => round($plannedPounds, 2),
            'recorded_pounds' => round($recordedPounds, 2),
            'pounds_progress_pct' => $calculator->percentage($recordedPounds, $plannedPounds),
            'open_timeout' => $openTimeout ? [
                'id' => $openTimeout->id,
                'timeout_name' => $openTimeout->timeout?->name,
                'start_date' => $openTimeout->start_date?->format('Y-m-d H:i:s'),
                'elapsed_hours' => $calculator->elapsedHours($openTimeout->start_date),
            ] : null,
        ];
    }
}
