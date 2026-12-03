<?php

namespace App\Http\Resources\Dashboards;

use App\Models\WeeklyPlanTaskTimeout;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Collection;

/**
 * Downtime by reason and line in the range, plus the timeouts open right now.
 * Resource: array{timeouts: Collection<int, WeeklyPlanTaskTimeout>, openTimeouts: Collection<int, WeeklyPlanTaskTimeout>}.
 */
class DashboardTimeoutsResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var Collection<int, WeeklyPlanTaskTimeout> $timeouts */
        $timeouts = $this->resource['timeouts'];
        /** @var Collection<int, WeeklyPlanTaskTimeout> $openTimeouts */
        $openTimeouts = $this->resource['openTimeouts'];

        return [
            'timeouts_count' => $timeouts->count(),
            'total_hours' => $this->sumHours($timeouts),
            'open_count' => $openTimeouts->count(),
            'by_reason' => $timeouts
                ->groupBy('timeout_id')
                ->map(fn (Collection $group) => [
                    'timeout_id' => $group->first()->timeout_id,
                    'timeout_name' => $group->first()->timeout?->name,
                    'timeouts_count' => $group->count(),
                    'hours' => $this->sumHours($group),
                ])
                ->sortByDesc('hours')
                ->values()
                ->all(),
            'by_line' => $timeouts
                ->groupBy(fn (WeeklyPlanTaskTimeout $timeout) => $timeout->task?->performance?->line_id)
                ->map(function (Collection $group) {
                    $line = $group->first()->task?->performance?->line;

                    return [
                        'line_id' => $line?->id,
                        'line_code' => $line?->code,
                        'line_name' => $line?->name,
                        'timeouts_count' => $group->count(),
                        'hours' => $this->sumHours($group),
                    ];
                })
                ->sortByDesc('hours')
                ->values()
                ->all(),
            'open' => $openTimeouts
                ->map(fn (WeeklyPlanTaskTimeout $timeout) => [
                    'id' => $timeout->id,
                    'weekly_plan_task_id' => $timeout->weekly_plan_task_id,
                    'line_code' => $timeout->task?->performance?->line?->code,
                    'line_name' => $timeout->task?->performance?->line?->name,
                    'sku_code' => $timeout->task?->performance?->sku?->code,
                    'timeout_name' => $timeout->timeout?->name,
                    'start_date' => $timeout->start_date?->format('Y-m-d H:i:s'),
                    'elapsed_hours' => round($this->hours($timeout), 2),
                    'observation' => $timeout->observation,
                ])
                ->values()
                ->all(),
        ];
    }

    /**
     * Rounded sum of the hours of the given timeouts.
     *
     * @param  Collection<int, WeeklyPlanTaskTimeout>  $timeouts
     */
    private function sumHours(Collection $timeouts): float
    {
        return round((float) $timeouts->sum(fn (WeeklyPlanTaskTimeout $timeout) => $this->hours($timeout)), 2);
    }

    /**
     * Stored duration of a closed timeout, or the hours elapsed until now for an open one.
     */
    private function hours(WeeklyPlanTaskTimeout $timeout): float
    {
        if ($timeout->duration_hours !== null) {
            return (float) $timeout->duration_hours;
        }

        if (! $timeout->start_date) {
            return 0.0;
        }

        return max(0, $timeout->start_date->diffInMinutes(now()) / 60);
    }
}
