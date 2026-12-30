<?php

namespace App\Services\WeeklyPlanTaskTimeouts;

use App\Errors\BadRequestError;
use App\Errors\NotFoundError;
use App\Interfaces\WeeklyPlanTasks\WeeklyPlanTasksServiceInterface;
use App\Interfaces\WeeklyPlanTaskTimeouts\WeeklyPlanTaskTimeoutsServiceInterface;
use App\Models\WeeklyPlanTask;
use App\Models\WeeklyPlanTaskTimeout;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Override;

class WeeklyPlanTaskTimeoutsService implements WeeklyPlanTaskTimeoutsServiceInterface
{
    public function __construct(private WeeklyPlanTasksServiceInterface $weeklyPlanTasksService) {}

    #[Override]
    public function getTaskTimeouts(string $taskId)
    {
        $task = $this->weeklyPlanTasksService->getWeeklyPlanTaskById($taskId);

        return $task->timeouts()
            ->with(['timeout', 'user'])
            ->orderBy('start_date')
            ->get();
    }

    /**
     * Open a timeout on a task in progress, revalidating the status and the open timeout under a row lock.
     *
     * @param  array{timeout_id: int, observation?: string|null}  $data
     */
    #[Override]
    public function startTimeout(string $taskId, array $data)
    {
        $task = $this->weeklyPlanTasksService->getWeeklyPlanTaskById($taskId);
        $this->ensureTaskInProgress($task);
        $this->ensureNoOpenTimeout($task);

        return DB::transaction(function () use ($task, $data) {
            $lockedTask = WeeklyPlanTask::lockForUpdate()->find($task->id);
            $this->ensureTaskInProgress($lockedTask);
            $this->ensureNoOpenTimeout($lockedTask);

            return WeeklyPlanTaskTimeout::create([
                'weekly_plan_task_id' => $lockedTask->id,
                'timeout_id' => $data['timeout_id'],
                'user_id' => auth()->user()->id,
                'start_date' => now(),
                'observation' => $data['observation'] ?? null,
            ]);
        });
    }

    /**
     * Close an open timeout with the server time and store its duration in hours.
     * The observation is replaced only when a non null one is sent.
     *
     * @param  array{observation?: string|null}  $data
     */
    #[Override]
    public function endTimeout(string $id, array $data)
    {
        $timeout = $this->getTimeoutById($id);
        $this->ensureTaskInProgress($timeout->task);

        if ($timeout->end_date !== null) {
            throw new BadRequestError('El tiempo muerto ya fue finalizado');
        }

        $endDate = now()->startOfSecond();

        $timeout->update([
            'end_date' => $endDate,
            'duration_hours' => round($timeout->start_date->diffInHours($endDate), 4),
            'observation' => $data['observation'] ?? $timeout->observation,
        ]);

        return $timeout;
    }

    /**
     * Change the type, observation and dates of an open or closed timeout, recalculating its duration.
     * Sending an end date on an open timeout closes it; a closed timeout cannot be reopened.
     * Once the task is finished only the dates can be corrected.
     *
     * @param  array{timeout_id?: int, observation?: string|null, start_date?: string, end_date?: string|null}  $data
     */
    #[Override]
    public function updateTimeout(string $id, array $data)
    {
        $timeout = $this->getTimeoutById($id);
        $isTaskFinished = $timeout->task->status == WeeklyPlanTask::STATUS_FINISHED;

        if (! $isTaskFinished) {
            $this->ensureTaskInProgress($timeout->task);
        }

        $attributes = array_intersect_key($data, array_flip(['timeout_id', 'observation']));

        if ($isTaskFinished && $timeout->fill($attributes)->isDirty()) {
            throw new BadRequestError('En una tarea finalizada solo se pueden corregir las fechas del tiempo muerto');
        }

        if (array_key_exists('start_date', $data) || array_key_exists('end_date', $data)) {
            $attributes += $this->resolveDates($timeout, $data);
        }

        $timeout->update($attributes);

        return true;
    }

    #[Override]
    public function deleteTimeout(string $id)
    {
        $timeout = $this->getTimeoutById($id);
        $this->ensureTaskInProgress($timeout->task);

        $timeout->delete();

        return true;
    }

    /**
     * Validate the new dates of a timeout and return them with the resulting duration in hours.
     *
     * @param  array{start_date?: string, end_date?: string|null}  $data
     * @return array{start_date: Carbon, end_date: Carbon|null, duration_hours: float|null}
     */
    private function resolveDates(WeeklyPlanTaskTimeout $timeout, array $data): array
    {
        if ($timeout->end_date !== null && array_key_exists('end_date', $data) && $data['end_date'] === null) {
            throw new BadRequestError('No se puede quitar la fecha de fin de un tiempo muerto finalizado');
        }

        $startDate = isset($data['start_date']) ? $this->parseDate($data['start_date']) : $timeout->start_date;
        $endDate = isset($data['end_date']) ? $this->parseDate($data['end_date']) : $timeout->end_date;

        if ($startDate->isFuture() || $endDate?->isFuture()) {
            throw new BadRequestError('Las fechas del tiempo muerto no pueden ser futuras');
        }

        if ($endDate?->lessThan($startDate)) {
            throw new BadRequestError('La fecha de fin no puede ser anterior a la fecha de inicio');
        }

        $taskStartDate = $timeout->task->start_date;

        if ($taskStartDate && $startDate->lessThan(Carbon::parse($taskStartDate)->startOfMinute())) {
            throw new BadRequestError('La fecha de inicio no puede ser anterior al inicio de la tarea');
        }

        $taskEndDate = $timeout->task->end_date;

        if ($taskEndDate && ($endDate ?? $startDate)->greaterThan(Carbon::parse($taskEndDate)->endOfMinute())) {
            throw new BadRequestError('Las fechas del tiempo muerto no pueden ser posteriores al fin de la tarea');
        }

        $this->ensureNoOverlap($timeout, $startDate, $endDate);

        return [
            'start_date' => $startDate,
            'end_date' => $endDate,
            'duration_hours' => $endDate ? round($startDate->diffInHours($endDate), 4) : null,
        ];
    }

    /**
     * Parse a date in the app timezone, the one used to store dates, converting it when it carries another offset.
     */
    private function parseDate(string $date): Carbon
    {
        return Carbon::parse($date)->setTimezone(config('app.timezone'))->startOfSecond();
    }

    /**
     * Timeouts of a task cannot overlap, otherwise its stopped hours would be counted twice. Compared by minute,
     * so dates sent without seconds can be adjacent to the ones registered by the server.
     */
    private function ensureNoOverlap(WeeklyPlanTaskTimeout $timeout, Carbon $startDate, ?Carbon $endDate): void
    {
        $overlaps = WeeklyPlanTaskTimeout::where('weekly_plan_task_id', $timeout->weekly_plan_task_id)
            ->whereKeyNot($timeout->id)
            ->when($endDate, fn ($query) => $query->where('start_date', '<', $endDate->copy()->startOfMinute()))
            ->where(fn ($query) => $query
                ->whereNull('end_date')
                ->orWhere('end_date', '>=', $startDate->copy()->startOfMinute()->addMinute()))
            ->exists();

        if ($overlaps) {
            throw new BadRequestError('Las fechas se traslapan con otro tiempo muerto de la tarea');
        }
    }

    private function getTimeoutById(string $id): WeeklyPlanTaskTimeout
    {
        $timeout = WeeklyPlanTaskTimeout::with('task')->find($id);

        if (! $timeout) {
            throw new NotFoundError('El tiempo muerto no existe');
        }

        return $timeout;
    }

    /**
     * Timeouts can only be registered or deleted while the task is in progress; only their dates can be corrected later.
     */
    private function ensureTaskInProgress(WeeklyPlanTask $task): void
    {
        if ($task->status != 4) {
            throw new BadRequestError('Solo se pueden registrar tiempos muertos en una tarea en progreso');
        }
    }

    /**
     * A task can only have one open timeout at a time.
     */
    private function ensureNoOpenTimeout(WeeklyPlanTask $task): void
    {
        if ($task->openTimeout()->exists()) {
            throw new BadRequestError('La tarea ya tiene un tiempo muerto abierto');
        }
    }
}
