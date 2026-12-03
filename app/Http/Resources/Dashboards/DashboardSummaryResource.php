<?php

namespace App\Http\Resources\Dashboards;

use App\Calculators\DashboardMetricsCalculator;
use App\Models\WeeklyPlanTask;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * General KPIs of the tasks in the range. Resource: Collection<int, WeeklyPlanTask>.
 */
class DashboardSummaryResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $countsByStatus = $this->resource->countBy('status');

        return [
            ...(new DashboardMetricsCalculator)->totals($this->resource),
            'by_status' => collect(WeeklyPlanTask::STATUS_LABELS)
                ->map(fn (string $label, int $status) => [
                    'status' => $status,
                    'status_message' => $label,
                    'tasks_count' => $countsByStatus->get($status, 0),
                ])
                ->values()
                ->all(),
        ];
    }
}
