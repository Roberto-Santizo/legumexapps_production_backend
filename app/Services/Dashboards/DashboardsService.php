<?php

namespace App\Services\Dashboards;

use App\Errors\NotFoundError;
use App\Interfaces\Dashboards\DashboardsServiceInterface;
use App\Interfaces\WeeklyPlans\WeeklyPlansServiceInterface;
use App\Models\WeeklyPlan;
use App\Models\WeeklyPlanTask;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Override;

class DashboardsService implements DashboardsServiceInterface
{
    public function __construct(private WeeklyPlansServiceInterface $weeklyPlansService) {}

    #[Override]
    public function getInProgressTasks(): Collection
    {
        return $this->tasksWithRecordedSums()
            ->with('openTimeout.timeout')
            ->where('status', WeeklyPlanTask::STATUS_IN_PROGRESS)
            ->orderBy('start_date')
            ->get();
    }

    #[Override]
    public function resolveWeeklyPlan(?string $weeklyPlanId): WeeklyPlan
    {
        if ($weeklyPlanId) {
            return $this->weeklyPlansService->getWeeklyPlanById($weeklyPlanId);
        }

        $today = CarbonImmutable::today();
        $weeklyPlan = WeeklyPlan::query()
            ->where('week', $today->isoWeek())
            ->where('year', $today->isoWeekYear())
            ->first();

        if (! $weeklyPlan) {
            throw new NotFoundError("No existe un plan semanal para la semana {$today->isoWeek()} - {$today->isoWeekYear()}");
        }

        return $weeklyPlan;
    }

    #[Override]
    public function getFinishedTasksByWeeklyPlan(WeeklyPlan $weeklyPlan): Collection
    {
        return $this->tasksWithRecordedSums()
            ->withSum('timeouts', 'duration_hours')
            ->where('weekly_plan_id', $weeklyPlan->id)
            ->where('status', WeeklyPlanTask::STATUS_FINISHED)
            ->orderBy('end_date')
            ->get();
    }

    #[Override]
    public function getScheduledTasksByWeeklyPlan(WeeklyPlan $weeklyPlan): Collection
    {
        return WeeklyPlanTask::query()
            ->with('performance.line')
            ->where('weekly_plan_id', $weeklyPlan->id)
            ->whereNotNull('operation_date')
            ->get();
    }

    /**
     * Task query with line, SKU, client and the sums of the recorded pounds.
     *
     * @return Builder<WeeklyPlanTask>
     */
    private function tasksWithRecordedSums(): Builder
    {
        return WeeklyPlanTask::query()
            ->with(['performance.sku.client', 'performance.line'])
            ->withSum('performanceRecords', 'net_weight')
            ->withSum('lotRecords', 'trimmed_lbs')
            ->withSum('productRecords', 'trimmed_lbs');
    }
}
