<?php

namespace App\Interfaces\WeeklyPlans;

use Illuminate\Http\Request;

interface WeeklyPlansServiceInterface
{
    public function getWeeklyPlans(?string $limit, Request $request);

    public function getWeeklyPlanById(string $id);

    public function updateWeeklyPlanById(string $id, array $data);

    public function getWeeklyPlanSummaryToday(string $id, ?string $date = null);

    public function getWeeklyPlanTasksByPlanId(string $id);

    /**
     * @return array{plan: \App\Models\WeeklyPlan, tasks: \Illuminate\Support\Collection<int, \App\Models\WeeklyPlanTask>}
     */
    public function getWeeklyPlanTasksForExport(string $id): array;
}
