<?php

namespace App\Http\Resources\Dashboards;

use App\Calculators\DashboardMetricsCalculator;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Collection;

/**
 * KPIs per production line. Resource: Collection<int, WeeklyPlanTask>.
 */
class DashboardLinesResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<int, array<string, mixed>>
     */
    public function toArray(Request $request): array
    {
        $calculator = new DashboardMetricsCalculator;

        return $this->resource
            ->groupBy(fn ($task) => $task->performance->line->id)
            ->map(function (Collection $tasks) use ($calculator) {
                $line = $tasks->first()->performance->line;

                return [
                    'line_id' => $line->id,
                    'line_code' => $line->code,
                    'line_name' => $line->name,
                    ...$calculator->totals($tasks),
                ];
            })
            ->sortBy('line_code')
            ->values()
            ->all();
    }
}
