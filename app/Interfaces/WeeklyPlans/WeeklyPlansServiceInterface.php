<?php

namespace App\Interfaces\WeeklyPlans;

use App\Models\WeeklyPlan;
use App\Models\WeeklyPlanTask;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

interface WeeklyPlansServiceInterface
{
    public function getWeeklyPlans(?string $limit, Request $request);

    public function getWeeklyPlanById(string $id);

    public function updateWeeklyPlanById(string $id, array $data);

    public function getWeeklyPlanSummaryToday(string $id, ?string $date = null);

    public function getWeeklyPlanTasksByPlanId(string $id);

    /**
     * @return array{plan: WeeklyPlan, tasks: Collection<int, WeeklyPlanTask>}
     */
    public function getWeeklyPlanTasksForExport(string $id): array;

    /**
     * @return array{plan: WeeklyPlan, tasks: Collection<int, WeeklyPlanTask>}
     */
    public function getWeeklyPlanPackingMaterialItemsForExport(string $id): array;
}
