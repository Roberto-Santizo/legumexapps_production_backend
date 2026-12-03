<?php

namespace App\Interfaces\Dashboards;

use App\Models\WeeklyPlanTask;
use App\Models\WeeklyPlanTaskTimeout;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

interface DashboardsServiceInterface
{
    /**
     * Resolve the dashboard date range: defaults to today and to a single day when only the start is given.
     *
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    public function resolveDateRange(?string $startDate, ?string $endDate): array;

    /**
     * Tasks whose operation date falls inside the range, with line, SKU, client and the recorded sums.
     *
     * @return Collection<int, WeeklyPlanTask>
     */
    public function getTasksInRange(CarbonImmutable $startDate, CarbonImmutable $endDate): Collection;

    /**
     * Timeouts started inside the range and every timeout still open.
     *
     * @return array{timeouts: Collection<int, WeeklyPlanTaskTimeout>, openTimeouts: Collection<int, WeeklyPlanTaskTimeout>}
     */
    public function getTimeoutsInRange(CarbonImmutable $startDate, CarbonImmutable $endDate): array;
}
