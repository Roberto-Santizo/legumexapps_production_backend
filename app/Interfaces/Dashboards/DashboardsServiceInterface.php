<?php

namespace App\Interfaces\Dashboards;

use App\Models\WeeklyPlan;
use App\Models\WeeklyPlanTask;
use Illuminate\Support\Collection;

interface DashboardsServiceInterface
{
    /**
     * Every task in progress, whatever its operation date, with line, SKU, client, open timeout and recorded sums.
     *
     * @return Collection<int, WeeklyPlanTask>
     */
    public function getInProgressTasks(): Collection;

    /**
     * Weekly plan by id, or the plan of the current ISO week when no id is given.
     */
    public function resolveWeeklyPlan(?string $weeklyPlanId): WeeklyPlan;

    /**
     * Finished tasks of a weekly plan, with line, SKU, client and recorded sums.
     *
     * @return Collection<int, WeeklyPlanTask>
     */
    public function getFinishedTasksByWeeklyPlan(WeeklyPlan $weeklyPlan): Collection;

    /**
     * Tasks of a weekly plan scheduled on a day (operation date set), with their line.
     *
     * @return Collection<int, WeeklyPlanTask>
     */
    public function getScheduledTasksByWeeklyPlan(WeeklyPlan $weeklyPlan): Collection;
}
