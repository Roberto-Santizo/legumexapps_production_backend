<?php

namespace App\Services\WeeklyPlanTaskEmployees;

use App\Errors\BadRequestError;
use App\Errors\NotFoundError;
use App\Interfaces\BiometricQueries\BiometricQueriesServiceInterface;
use App\Interfaces\LineActivities\LineActivitiesServiceInterface;
use App\Interfaces\Lines\LinesServiceInterface;
use App\Interfaces\WeeklyPlanTaskEmployees\WeeklyPlanTaskEmployeesServiceInterface;
use App\Interfaces\WeeklyPlanTasks\WeeklyPlanTasksServiceInterface;
use App\Models\Line;
use App\Models\LineActivity;
use App\Models\Position;
use App\Models\WeeklyPlanTask;
use App\Models\WeeklyPlanTaskEmployee;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Override;

class WeeklyPlanTaskEmployeesService implements WeeklyPlanTaskEmployeesServiceInterface
{
    public function __construct(
        private WeeklyPlanTasksServiceInterface $weeklyPlanTasksService,
        private BiometricQueriesServiceInterface $biometricQueriesService,
        private LineActivitiesServiceInterface $lineActivitiesService,
        private LinesServiceInterface $linesService,
    ) {}

    #[Override]
    public function getAvailableEmployees(string $taskId)
    {
        $task = $this->weeklyPlanTasksService->getWeeklyPlanTaskById($taskId);
        $lineCode = $task->performance?->line?->code;

        if (! $lineCode) {
            return [];
        }

        return $this->biometricQueriesService->getEmployeesByLineCode($lineCode);
    }

    #[Override]
    public function getTaskEmployees(string $taskId)
    {
        $task = $this->weeklyPlanTasksService->getWeeklyPlanTaskById($taskId);
        $employees = $task->employees()->with(['catalogPosition.activity', 'lineActivity.activity'])->get();

        return $employees;
    }

    #[Override]
    public function confirmEmployees(string $taskId, array $data)
    {
        $task = $this->weeklyPlanTasksService->getWeeklyPlanTaskById($taskId);
        $line = $this->getTaskLine($task);

        $codes = array_column($data['employees'], 'position');
        $positions = Position::where('line_id', $line->id)->whereIn('code', $codes)->get()->keyBy('code');

        $lineActivityIds = array_map('intval', array_column($data['employees'], 'line_activity_id'));
        $lineActivities = LineActivity::whereIn('id', array_unique($lineActivityIds))->get()->keyBy('id');
        $firstPosition = $line->positions()->first();

        if ($line->is_wildcard && ! $firstPosition) {
            throw new BadRequestError('La línea debería de tener por lo menos una posición');
        }

        $errors = [];
        $bulkData = [];
        $now = now();

        foreach ($data['employees'] as $employee) {
            $position = $positions->get($employee['position']);
            $lineActivityId = (int) $employee['line_activity_id'];
            $lineActivity = $lineActivities->get($lineActivityId);
            $hasErrors = false;

            if (! $line->is_wildcard && ! $position) {
                $errors[] = "La posición '{$employee['position']}' no existe";
                $hasErrors = true;
            }

            if (! $lineActivity) {
                $errors[] = "La actividad de la línea '{$lineActivityId}' no existe";
                $hasErrors = true;
            }

            if ($hasErrors) {
                continue;
            }

            $bulkData[] = [
                'weekly_plan_task_id' => $task->id,
                'code' => $employee['code'],
                'name' => $employee['name'],
                'position' => $employee['position'],
                'position_id' => $line->is_wildcard ? $firstPosition->id : $position->id,
                'line_activity_id' => $lineActivity->id,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        if (! empty($errors)) {
            throw new BadRequestError(implode(PHP_EOL, $errors));
        }

        $this->storeAssignments($task, $bulkData);

        return null;
    }

    /**
     * Active assignments of the line's last finished task, to be reused as a confirmEmployees request.
     *
     * @return Collection<int, WeeklyPlanTaskEmployee>
     */
    #[Override]
    public function getLastEmployeesConfiguration(string $lineCode)
    {
        $line = $this->linesService->getLineByCode($lineCode);

        $task = WeeklyPlanTask::whereNotNull('end_date')
            ->whereHas('performance', fn ($query) => $query->where('line_id', $line->id))
            ->latest('end_date')
            ->latest('id')
            ->first();

        if (! $task) {
            throw new NotFoundError('La línea no tiene tareas finalizadas');
        }

        return $task->employees()->with('catalogPosition')->orderBy('id')->get();
    }

    /**
     * Same as confirmEmployees, but each employee's line activity is resolved from
     * the task line and the activity of the position found by its code.
     *
     * @param  array{employees: array<int, array{code: string, name: string, position: string}>}  $data
     */
    #[Override]
    public function confirmEmployeesByPosition(string $taskId, array $data)
    {
        $task = $this->weeklyPlanTasksService->getWeeklyPlanTaskById($taskId);
        $line = $this->getTaskLine($task);

        if ($line->is_wildcard) {
            throw new BadRequestError('La línea es de comodines, no se puede confirmar por posición');
        }

        $codes = array_column($data['employees'], 'position');
        $positions = Position::with('activity')->where('line_id', $line->id)->whereIn('code', $codes)->get()->keyBy('code');

        $activityIds = $positions->pluck('activity_id')->filter()->unique()->values();
        $lineActivities = LineActivity::where('line_id', $line->id)
            ->whereIn('activity_id', $activityIds)
            ->get()
            ->keyBy('activity_id');

        $errors = [];
        $bulkData = [];
        $now = now();

        foreach ($data['employees'] as $employee) {
            $position = $positions->get($employee['position']);

            if (! $position) {
                $errors[] = "La posición '{$employee['position']}' no existe";

                continue;
            }

            if (! $position->activity_id) {
                $errors[] = "La posición '{$position->code}' no tiene una actividad asignada";

                continue;
            }

            $lineActivity = $lineActivities->get($position->activity_id);

            if (! $lineActivity) {
                $errors[] = "La actividad '{$position->activity?->name}' de la posición '{$position->code}' no está asignada a la línea de la tarea";

                continue;
            }

            $bulkData[] = [
                'weekly_plan_task_id' => $task->id,
                'code' => $employee['code'],
                'name' => $employee['name'],
                'position' => $employee['position'],
                'position_id' => $position->id,
                'line_activity_id' => $lineActivity->id,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        if (! empty($errors)) {
            throw new BadRequestError(implode(PHP_EOL, $errors));
        }

        $this->storeAssignments($task, $bulkData);

        return null;
    }

    #[Override]
    public function removeEmployee(string $assignmentId)
    {
        $assignment = $this->getAssignmentById($assignmentId);
        $task = $assignment->task;
        $this->ensureTaskAcceptsEmployeeChanges($task);

        if ($task->employees()->count() <= 1) {
            throw new BadRequestError('La tarea debe tener al menos un empleado asignado');
        }

        $assignment->delete();

        return null;
    }

    /**
     * @param  array{line_activity_id: int}  $data
     */
    #[Override]
    public function updateEmployeeActivity(string $assignmentId, array $data)
    {
        $assignment = $this->getAssignmentById($assignmentId);
        $task = $assignment->task;
        $this->ensureTaskAcceptsEmployeeChanges($task);

        $line = $this->getTaskLine($task);
        $lineActivity = $this->lineActivitiesService->getLineActivityById((string) $data['line_activity_id']);

        if ($lineActivity->line_id !== $line->id) {
            throw new BadRequestError("La actividad '{$lineActivity->activity->name}' no pertenece a la línea de la tarea");
        }

        $assignment->update(['line_activity_id' => $lineActivity->id]);

        return null;
    }

    /**
     * Inserts every assignment and moves the task to status 3 atomically: all rows or none.
     *
     * @param  list<array<string, mixed>>  $bulkData
     */
    private function storeAssignments(WeeklyPlanTask $task, array $bulkData): void
    {
        DB::transaction(function () use ($task, $bulkData) {
            WeeklyPlanTaskEmployee::insert($bulkData);
            $task->status = 3;
            $task->save();
        });
    }

    /**
     * Active assignment by id; soft deleted rows are excluded.
     */
    private function getAssignmentById(string $id): WeeklyPlanTaskEmployee
    {
        $assignment = WeeklyPlanTaskEmployee::find($id);
        if (! $assignment) {
            throw new NotFoundError('La asignación no existe');
        }

        return $assignment;
    }

    /**
     * Line of the task's line SKU, used for the wildcard flag and the biometric lookup.
     */
    private function getTaskLine(WeeklyPlanTask $task): Line
    {
        $line = $task->performance?->line;

        if (! $line) {
            throw new BadRequestError('La tarea no tiene una línea asignada');
        }

        return $line;
    }

    /**
     * Individual changes are only allowed while the task is ready for execution or in progress.
     */
    private function ensureTaskAcceptsEmployeeChanges(WeeklyPlanTask $task): void
    {
        if (! in_array($task->status, [3, 4])) {
            throw new BadRequestError('Solo se puede modificar el personal de una tarea lista para ejecución o en progreso');
        }
    }

    /**
     * Confirmation is only allowed once, while the task is in status 2.
     */
    private function ensureTaskAwaitsEmployeeConfirmation(WeeklyPlanTask $task): void
    {
        if ($task->status != 2) {
            throw new BadRequestError('La tarea no está lista para confirmar asignaciones');
        }

        if ($task->employees()->exists()) {
            throw new BadRequestError('La tarea ya tiene personal asignado');
        }
    }
}
