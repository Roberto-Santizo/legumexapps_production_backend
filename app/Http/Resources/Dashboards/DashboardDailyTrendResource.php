<?php

namespace App\Http\Resources\Dashboards;

use App\Calculators\DashboardMetricsCalculator;
use Carbon\CarbonPeriod;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Arr;

/**
 * One row per day of the range, days without tasks included.
 * Resource: array{tasks: Collection<int, WeeklyPlanTask>, startDate: CarbonImmutable, endDate: CarbonImmutable}.
 */
class DashboardDailyTrendResource extends JsonResource
{
    /**
     * Metrics of each day.
     *
     * @var array<int, string>
     */
    private const DAY_KEYS = [
        'tasks_count',
        'finished_tasks',
        'planned_boxes',
        'produced_boxes',
        'boxes_progress_pct',
        'planned_hours',
        'actual_hours',
        'planned_pounds',
        'recorded_pounds',
        'pounds_progress_pct',
    ];

    /**
     * Transform the resource into an array.
     *
     * @return array<int, array<string, mixed>>
     */
    public function toArray(Request $request): array
    {
        $calculator = new DashboardMetricsCalculator;
        $tasksByDate = $this->resource['tasks']->groupBy(fn ($task) => $task->operation_date->format('Y-m-d'));

        return collect(CarbonPeriod::create($this->resource['startDate'], $this->resource['endDate']))
            ->map(function ($date) use ($calculator, $tasksByDate) {
                $day = $date->format('Y-m-d');

                return [
                    'date' => $day,
                    ...Arr::only($calculator->totals($tasksByDate->get($day, collect())), self::DAY_KEYS),
                ];
            })
            ->values()
            ->all();
    }
}
