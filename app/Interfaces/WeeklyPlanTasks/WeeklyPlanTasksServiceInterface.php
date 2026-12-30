<?php

namespace App\Interfaces\WeeklyPlanTasks;

use App\Enums\CaptureType;
use App\Enums\PackingMaterialTransactionType;
use App\Models\WeeklyPlanTask;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

interface WeeklyPlanTasksServiceInterface
{
    public function createWeeklyPlanTask(array $data, mixed $user);

    public function getWeeklyPlanTasks(?string $limit, Request $request);

    public function getWeeklyPlanTaskById(string $id);

    public function updateWeeklyPlanTaskById(array $data, string $id);

    public function updateWeeklyPlanTaskStatus(string $id, int $status): WeeklyPlanTask;

    public function deletePackingMaterialTransactionsByType(WeeklyPlanTask $task, PackingMaterialTransactionType $type): void;

    public function deleteWeeklyPlanTaskById(string $id);

    public function assignOperationDate(array $tasksIds, string $operationDate);

    public function splitWeeklyPlanTask(string $taskId, array $portions);

    public function getPackingMaterialItemsByTaskId(string $id);

    public function getPackingMaterialReturnItemsByTaskId(string $id): array;

    public function startWeeklyPlanTask(string $id);

    public function endWeeklyPlanTask(string $id, array $data);

    public function getCaptureLineFields(WeeklyPlanTask $task, CaptureType $captureType): Collection;

    public function getWeeklyPlanTaskForProductionControl(string $id): WeeklyPlanTask;
}
