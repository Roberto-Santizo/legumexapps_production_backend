<?php

namespace App\Services\Dashboards;

use App\Errors\BadRequestError;
use App\Interfaces\Dashboards\DashboardsServiceInterface;
use App\Models\WeeklyPlanTask;
use App\Models\WeeklyPlanTaskTimeout;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Override;

class DashboardsService implements DashboardsServiceInterface
{
    /**
     * Maximum number of days a dashboard range may cover.
     */
    private const MAX_RANGE_DAYS = 92;

    #[Override]
    public function resolveDateRange(?string $startDate, ?string $endDate): array
    {
        $start = $startDate ? CarbonImmutable::createFromFormat('Y-m-d', $startDate)->startOfDay() : CarbonImmutable::today();
        $end = $endDate ? CarbonImmutable::createFromFormat('Y-m-d', $endDate)->startOfDay() : $start;

        if ($end->lessThan($start)) {
            throw new BadRequestError('La fecha final no puede ser menor a la fecha inicial');
        }

        if ($start->diffInDays($end) + 1 > self::MAX_RANGE_DAYS) {
            throw new BadRequestError('El rango de fechas no puede ser mayor a '.self::MAX_RANGE_DAYS.' días');
        }

        return [$start, $end];
    }

    #[Override]
    public function getTasksInRange(CarbonImmutable $startDate, CarbonImmutable $endDate): Collection
    {
        return WeeklyPlanTask::query()
            ->with(['performance.sku.client', 'performance.line'])
            ->withSum('performanceRecords', 'net_weight')
            ->withSum('lotRecords', 'trimmed_lbs')
            ->withSum('productRecords', 'trimmed_lbs')
            ->withSum('timeouts', 'duration_hours')
            ->whereBetween('operation_date', [$startDate->startOfDay(), $endDate->endOfDay()])
            ->orderBy('operation_date')
            ->get();
    }

    #[Override]
    public function getTimeoutsInRange(CarbonImmutable $startDate, CarbonImmutable $endDate): array
    {
        $relations = ['timeout', 'task.performance.line', 'task.performance.sku'];

        return [
            'timeouts' => WeeklyPlanTaskTimeout::query()
                ->with($relations)
                ->whereBetween('start_date', [$startDate->startOfDay(), $endDate->endOfDay()])
                ->get(),
            'openTimeouts' => WeeklyPlanTaskTimeout::query()
                ->with($relations)
                ->whereNull('end_date')
                ->orderBy('start_date')
                ->get(),
        ];
    }
}
