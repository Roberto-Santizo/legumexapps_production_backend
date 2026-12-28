<?php

namespace App\Interfaces\DraftWeeklyPlans;

use App\Models\DraftWeeklyPlan;
use App\Models\DraftWeeklyPlanTask;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

interface DraftWeeklyPlansServiceInterface
{
    public function createDraftWeeklyPlan(array $data);

    public function getDraftWeeklyPlans(?string $limit, Request $request);

    public function getDraftWeeklyPlanById(string $id);

    public function updateDraftWeeklyPlanById(string $id, array $data);

    public function deleteDraftWeeklyPlanById(string $id);

    public function confirmDraftWeeklyPlanById(string $id);

    public function getHoursPerLine(string $id);

    /**
     * @return array{plan: DraftWeeklyPlan, tasks: Collection<int, DraftWeeklyPlanTask>}
     */
    public function getDraftWeeklyPlanTasksForExport(string $id): array;
}
