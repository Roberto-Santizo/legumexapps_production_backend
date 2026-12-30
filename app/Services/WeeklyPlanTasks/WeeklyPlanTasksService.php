<?php

namespace App\Services\WeeklyPlanTasks;

use App\Calculators\PackingMaterialReturnCalculator;
use App\Enums\CaptureType;
use App\Enums\PackingMaterialTransactionType;
use App\Errors\BadRequestError;
use App\Errors\NotFoundError;
use App\Helpers\MailHandler;
use App\Helpers\OperationDateValidator;
use App\Interfaces\WeeklyPlanTasks\WeeklyPlanTasksServiceInterface;
use App\Mail\PackingMaterialReturnRequired;
use App\Mail\WeeklyPlanTaskChanged;
use App\Mail\WeeklyPlanTasksOperationDateAssigned;
use App\Models\LineField;
use App\Models\LineSku;
use App\Models\PackingMaterialTransactionItem;
use App\Models\WeeklyPlanTask;
use App\Observers\WeeklyPlanTaskObserver;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Override;

class WeeklyPlanTasksService implements WeeklyPlanTasksServiceInterface
{
    public function __construct(private PackingMaterialReturnCalculator $packingMaterialReturnCalculator) {}

    #[Override]
    public function createWeeklyPlanTask(array $data, mixed $user)
    {
        OperationDateValidator::ensureIsNotPast($data['operation_date']);

        $performance = LineSku::find($data['line_sku_id'], ['*'])->load(['sku']);
        $sku = $performance->sku;
        $total_lbs = $data['boxes'] * $sku->presentation;

        $payload = [
            'boxes' => $data['boxes'],
            'pallets' => $sku->boxes_per_pallet ? $data['boxes'] / $sku->boxes_per_pallet : 0,
            'hours' => $total_lbs / $performance->lbs_performance,
            'destination' => $data['destination'],
            'operation_date' => $data['operation_date'],
            'weekly_plan_id' => $data['weekly_plan_id'],
            'line_sku_id' => $data['line_sku_id'],
            'created_by' => $user->id,
        ];

        $weeklyPlanTask = WeeklyPlanTask::create($payload);

        if (WeeklyPlanTaskChanged::isWithinSendingHours()) {
            $this->notifyWeeklyPlanTaskCreated($weeklyPlanTask, $performance, $user->name);
        }

        return $weeklyPlanTask;
    }

    /**
     * Email the weekly plan task recipients the initial values of a newly created task.
     * Relations are queried apart from the task so they do not leak into the endpoint response.
     */
    private function notifyWeeklyPlanTaskCreated(WeeklyPlanTask $task, LineSku $performance, string $userName): void
    {
        $weeklyPlan = $task->weeklyPlan()->first();

        $changes = array_map(fn (string $field): array => [
            'field' => $field,
            'old' => null,
            'new' => $task->{$field} === null ? null : (string) $task->{$field},
        ], WeeklyPlanTask::LOGGED_FIELDS);

        MailHandler::notifyWeeklyPlanTaskRecipients(new WeeklyPlanTaskChanged(
            'created',
            $task->id,
            $userName,
            now(config('app.timezone')),
            $changes,
            $weeklyPlan ? "Semana {$weeklyPlan->week} · {$weeklyPlan->year}" : null,
            $performance->sku?->product_name,
            $performance->line?->name,
            $performance->sku?->code,
            (int) $task->boxes,
            (float) $task->pallets,
        ));
    }

    #[Override]
    public function getWeeklyPlanTasks(?string $limit, Request $request)
    {
        $query = WeeklyPlanTask::query();
        $query->with(['performance', 'performance.sku', 'performance.line', 'performance.line.positions', 'openTimeout']);
        $query->withSum('performanceRecords', 'net_weight');
        $query->withSum('lotRecords', 'trimmed_lbs');
        $query->withSum('productRecords', 'net_weight');
        $query->withSum('timeouts', 'duration_hours');

        if ($request->query('weeklyPlanId')) {
            $query->where('weekly_plan_id', $request->query('weeklyPlanId'));
        }

        if ($request->query('lineCode')) {
            $query->whereHas('performance', function ($p0) use ($request) {
                $p0->whereHas('line', function ($p1) use ($request) {
                    $p1->where('code', '=', $request->query('lineCode'));
                });
            });
        }

        if ($request->query('lineId')) {
            $query->whereHas('performance', function ($performance) use ($request) {
                $performance->where('line_id', $request->query('lineId'));
            });
        }

        if ($request->query('skuCode')) {
            $query->whereHas('performance.sku', function ($sku) use ($request) {
                $sku->where('code', 'LIKE', '%'.$request->query('skuCode').'%');
            });
        }

        if ($request->query('operationDate')) {
            $query->whereDate('operation_date', $request->query('operationDate'));
        }

        if ($request->query('noOperationDate')) {
            $query->whereNull('operation_date');
        }

        if ($request->query('status')) {
            $query->where('status', $request->query('status'));
        }

        if ($limit) {
            return $query->paginate($limit);
        }

        return $query->get();
    }

    #[Override]
    public function getWeeklyPlanTaskById(string $id)
    {
        $weeklyPlanTask = WeeklyPlanTask::with('openTimeout')
            ->withSum('performanceRecords', 'net_weight')
            ->withSum('performanceRecords', 'scale_weight')
            ->withSum('performanceRecords', 'boxes')
            ->withSum('lotRecords', 'trimmed_lbs')
            ->withSum('lotRecords', 'intake_lbs')
            ->withSum('productRecords', 'net_weight')
            ->withSum('timeouts', 'duration_hours')
            ->find($id);
        if (! $weeklyPlanTask) {
            throw new NotFoundError('La tarea del plan semanal no existe');
        }

        return $weeklyPlanTask;
    }

    #[Override]
    public function updateWeeklyPlanTaskById(array $data, string $id)
    {
        $weeklyPlanTask = $this->getWeeklyPlanTaskById($id);
        OperationDateValidator::ensureIsNotPast($data['operation_date'] ?? null, $weeklyPlanTask->operation_date);
        $weeklyPlanTask->update($data);

        return true;
    }

    /**
     * Manual correction of the task status: any status can be set from any other.
     * Moving to status 1 or 2 resets the task as if it had never started, moving to 5 stamps both dates with the
     * current time and reopening a finished task clears its end date. Sending the current status changes nothing.
     */
    #[Override]
    public function updateWeeklyPlanTaskStatus(string $id, int $status): WeeklyPlanTask
    {
        $weeklyPlanTask = $this->getWeeklyPlanTaskById($id);

        DB::transaction(function () use ($weeklyPlanTask, $status): void {
            $lockedTask = WeeklyPlanTask::lockForUpdate()->find($weeklyPlanTask->id);
            $currentStatus = (int) $lockedTask->status;

            if ($currentStatus === $status) {
                return;
            }

            $attributes = ['status' => $status];

            if (in_array($status, [WeeklyPlanTask::STATUS_PENDING_PACKING_MATERIAL, WeeklyPlanTask::STATUS_PENDING_ASSIGNMENTS], true)) {
                $this->deleteExecutionRecords($lockedTask);

                $attributes += [
                    'start_date' => null,
                    'end_date' => null,
                    'produced_boxes' => null,
                    'produced_pallets' => null,
                    'weighed_pounds' => null,
                    'waste_pounds' => null,
                ];
            } elseif ($status === WeeklyPlanTask::STATUS_FINISHED) {
                $now = now();
                $attributes += ['start_date' => $now, 'end_date' => $now];
            } elseif ($currentStatus === WeeklyPlanTask::STATUS_FINISHED) {
                $attributes['end_date'] = null;
            }

            $lockedTask->update($attributes);
        });

        return $this->getWeeklyPlanTaskById($id);
    }

    /**
     * Permanently delete everything recorded since the employees confirmation: assignments (removed ones included),
     * timeouts, captures and the packing material return. Deliveries, observations and the change log are kept.
     */
    private function deleteExecutionRecords(WeeklyPlanTask $task): void
    {
        $task->employees()->withTrashed()->forceDelete();
        $task->timeouts()->delete();
        $task->performanceRecords()->delete();
        $task->lotRecords()->delete();
        $task->productRecords()->delete();
        $task->grnRecords()->delete();

        $this->deletePackingMaterialTransactionsByType($task, PackingMaterialTransactionType::Return);
    }

    /**
     * Delete the packing material transactions of the given type registered for a task, along with their items.
     */
    #[Override]
    public function deletePackingMaterialTransactionsByType(WeeklyPlanTask $task, PackingMaterialTransactionType $type): void
    {
        $transactionIds = $task->packingMaterialTransactions()->where('type', $type)->pluck('id');

        PackingMaterialTransactionItem::whereIn('pm_transaction_id', $transactionIds)->delete();
        $task->packingMaterialTransactions()->whereKey($transactionIds)->delete();
    }

    #[Override]
    public function deleteWeeklyPlanTaskById(string $id)
    {
        $weeklyPlanTask = $this->getWeeklyPlanTaskById($id);
        $weeklyPlanTask->delete();

        return true;
    }

    #[Override]
    public function assignOperationDate(array $tasksIds, string $operationDate)
    {
        OperationDateValidator::ensureIsNotPast($operationDate);

        $changedTasks = WeeklyPlanTaskObserver::withoutMail(function () use ($tasksIds, $operationDate) {
            return DB::transaction(function () use ($tasksIds, $operationDate) {
                $tasks = WeeklyPlanTask::with(['weeklyPlan', 'performance.sku', 'performance.line'])
                    ->whereIn('id', $tasksIds)
                    ->get();
                $changedTasks = [];

                foreach ($tasks as $task) {
                    $previousOperationDate = $task->operation_date;

                    $task->update(['operation_date' => $operationDate]);

                    if ($task->wasChanged('operation_date')) {
                        $weeklyPlan = $task->weeklyPlan;

                        $changedTasks[] = [
                            'id' => $task->id,
                            'oldOperationDate' => $previousOperationDate === null ? null : (string) $previousOperationDate,
                            'productName' => $task->performance?->sku?->product_name,
                            'lineName' => $task->performance?->line?->name,
                            'weeklyPlan' => $weeklyPlan ? "Semana {$weeklyPlan->week} · {$weeklyPlan->year}" : null,
                            'skuCode' => $task->performance?->sku?->code,
                            'boxes' => (int) $task->boxes,
                            'pallets' => (float) $task->pallets,
                        ];
                    }
                }

                return $changedTasks;
            });
        });

        if ($changedTasks !== []) {
            MailHandler::notifyWeeklyPlanTaskRecipients(new WeeklyPlanTasksOperationDateAssigned(
                operationDate: $operationDate,
                userName: auth()->user()->name,
                changedAt: now(),
                tasks: $changedTasks,
            ));
        }

        return true;
    }

    /**
     * Split a weekly plan task into several tasks, one per date/boxes portion, then delete the original task.
     *
     * @param  array<int, array{boxes: int, operation_date: string}>  $portions
     */
    #[Override]
    public function splitWeeklyPlanTask(string $taskId, array $portions)
    {
        $task = $this->getWeeklyPlanTaskById($taskId);
        $task->load(['performance.sku']);

        if ($task->produced_boxes || $task->produced_pallets || $task->start_date || $task->status > 2) {
            throw new BadRequestError('No se puede dividir una tarea que ya inició o tiene producción registrada');
        }

        $portionsBoxes = array_sum(array_column($portions, 'boxes'));
        if ($portionsBoxes !== $task->boxes) {
            throw new BadRequestError("La suma de las cajas divididas ({$portionsBoxes}) no coincide con el total de la tarea ({$task->boxes})");
        }

        foreach ($portions as $portion) {
            OperationDateValidator::ensureIsNotPast($portion['operation_date']);
        }

        $performance = $task->performance;
        $sku = $performance->sku;

        $newTaskIds = DB::transaction(function () use ($task, $portions, $performance, $sku) {
            $newTaskIds = [];

            foreach ($portions as $portion) {
                $totalLbs = $portion['boxes'] * $sku->presentation;

                $newTask = WeeklyPlanTask::create([
                    'boxes' => $portion['boxes'],
                    'pallets' => $portion['boxes'] / $sku->boxes_per_pallet,
                    'hours' => $totalLbs / $performance->lbs_performance,
                    'destination' => $task->destination,
                    'operation_date' => $portion['operation_date'],
                    'weekly_plan_id' => $task->weekly_plan_id,
                    'line_sku_id' => $task->line_sku_id,
                    'status' => $task->status,
                ]);

                $newTaskIds[] = $newTask->id;
            }

            $task->delete();

            return $newTaskIds;
        });

        return WeeklyPlanTask::whereIn('id', $newTaskIds)->with(['performance.sku', 'performance.line', 'performance.line.positions', 'openTimeout'])->withSum('performanceRecords', 'net_weight')->withSum('lotRecords', 'trimmed_lbs')->withSum('productRecords', 'net_weight')->withSum('timeouts', 'duration_hours')->get();
    }

    /**
     * Get the packing material items related to the SKU of the given weekly plan task.
     */
    #[Override]
    public function getPackingMaterialItemsByTaskId(string $id)
    {
        $task = $this->getWeeklyPlanTaskById($id);
        $task->load(['performance.sku.packingMaterialItems.item']);

        if (! $task->performance?->sku) {
            throw new NotFoundError('La tarea del plan semanal no tiene un SKU asociado');
        }

        return $task;
    }

    /**
     * Get the packing material to return for a finished task: one row per delivered item with the suggested quantity.
     * The task must be finished, belong to a line that is not product, have deliveries and no return yet.
     *
     * @return array{missing_boxes: float, rows: array<int, array{item: PackingMaterialTransactionItem, delivered_quantity: float, quantity: float}>}
     */
    #[Override]
    public function getPackingMaterialReturnItemsByTaskId(string $id): array
    {
        $task = $this->getWeeklyPlanTaskById($id);
        $task->load([
            'performance.sku.packingMaterialItems.item',
            'performance.line',
            'packingMaterialTransactions.items.packingMaterial',
        ]);

        if (! $task->performance?->sku) {
            throw new NotFoundError('La tarea del plan semanal no tiene un SKU asociado');
        }

        if ((int) $task->status !== WeeklyPlanTask::STATUS_FINISHED) {
            throw new BadRequestError('Solo se pueden consultar devoluciones de una tarea finalizada');
        }

        if ($task->performance->line?->capture_type === CaptureType::Product) {
            throw new BadRequestError('La línea de la tarea no admite devoluciones de material de empaque');
        }

        $transactions = $task->packingMaterialTransactions;

        if ($transactions->contains(fn ($transaction): bool => $transaction->type === PackingMaterialTransactionType::Return)) {
            throw new BadRequestError('La tarea ya tiene una devolución de material de empaque registrada');
        }

        if (! $transactions->contains(fn ($transaction): bool => $transaction->type === PackingMaterialTransactionType::Delivery)) {
            throw new BadRequestError('La tarea no tiene entregas de material de empaque registradas');
        }

        return $this->packingMaterialReturnCalculator->calculate($task);
    }

    /**
     * Start a task ready for execution: set its start date and move it from status 3 to 4.
     */
    #[Override]
    public function startWeeklyPlanTask(string $id)
    {
        return $this->transitionWeeklyPlanTask($id, 3, 4, fn () => [
            'start_date' => now(),
        ], 'Solo se puede iniciar una tarea lista para ejecución');
    }

    /**
     * End a task in progress: record its production, set its end date and move it from status 4 to 5.
     * Produced pallets are derived from the SKU boxes per pallet, or 0 when the SKU does not define it.
     * Waste pounds keep the value the task already had when they are not sent.
     * The open timeout check runs under the task row lock so it cannot race with a timeout being started.
     *
     * @param  array{produced_boxes: int, weighed_pounds: float, waste_pounds?: ?float}  $data
     */
    #[Override]
    public function endWeeklyPlanTask(string $id, array $data)
    {
        $task = $this->getWeeklyPlanTaskById($id);
        if ($task->status == 5) {
            throw new BadRequestError('La tarea ya fue cerrada', 400);
        }

        switch ($task->performance->line->capture_type->value) {
            case 'lot':
                $this->endWeeklyPlanLotTask($task);
                break;
            case 'product':
                $this->endWeeklyPlanProductTask($task);
                break;
            case 'pallet':
                $this->endWeeklyPlanPalletTask($task, $data);
                break;
            default:
                break;
        }

        $this->notifyPackingMaterialReturn($task);

        return $task;
    }

    /**
     * Email the warehouse the packing material to return when a finished task produced fewer boxes than planned.
     * Skipped for product lines, tasks without deliveries or with nothing to return. Any failure is logged and
     * never breaks the task closing.
     */
    private function notifyPackingMaterialReturn(WeeklyPlanTask $task): void
    {
        try {
            $returnTask = $task->fresh([
                'weeklyPlan',
                'performance.sku.packingMaterialItems.item',
                'performance.line',
                'packingMaterialTransactions.items.packingMaterial',
            ]);

            if ($returnTask->performance?->line?->capture_type === CaptureType::Product) {
                return;
            }

            if ((float) ($returnTask->produced_boxes ?? 0) >= (float) $returnTask->boxes) {
                return;
            }

            $hasDeliveries = $returnTask->packingMaterialTransactions
                ->contains(fn ($transaction): bool => $transaction->type === PackingMaterialTransactionType::Delivery);

            if (! $hasDeliveries) {
                return;
            }

            $result = $this->packingMaterialReturnCalculator->calculate($returnTask);

            $hasQuantityToReturn = collect($result['rows'])->contains(fn (array $row): bool => $row['quantity'] > 0);

            if (! $hasQuantityToReturn) {
                return;
            }

            MailHandler::notifyPackingMaterialReturnRecipients(
                new PackingMaterialReturnRequired($returnTask, $result['missing_boxes'], $result['rows'])
            );
        } catch (\Throwable $th) {
            Log::error('No se pudo notificar la devolución de material de empaque.', [
                'weekly_plan_task_id' => $task->id,
                'message' => $th->getMessage(),
            ]);
        }
    }

    public function endWeeklyPlanLotTask(mixed $task)
    {
        if ($task->lotRecords->count() == 0) {
            throw new BadRequestError('La tarea no cuenta con tomas de rendimientos asociados');
        }
        $sku = $task->performance->sku;

        $task->weighed_pounds = $task['lot_records_sum_intake_lbs'];
        $producedBoxes = $task['lot_records_sum_trimmed_lbs'] / $sku->presentation;
        $task->produced_boxes = (int) round($producedBoxes);
        $task->produced_pallets = $sku->boxes_per_pallet ? $producedBoxes / $sku->boxes_per_pallet : 0;
        $this->closeWeeklyPlanTask($task, 5);

        return $task;
    }

    public function endWeeklyPlanPalletTask(mixed $task, array $data)
    {
        $boxes_per_pallet = $task->performance->sku->boxes_per_pallet;
        if ($task->performanceRecords->count() == 0) {
            throw new BadRequestError('La tarea no cuenta con tomas de rendimientos asociados');
        }

        $task->weighed_pounds = $task['performance_records_sum_scale_weight'];
        $task->produced_boxes = $task['performance_records_sum_boxes'];
        $task->produced_pallets = $boxes_per_pallet ? $task->produced_boxes / $task->performance->sku->boxes_per_pallet : 0;
        $task->waste_pounds = $data['waste_pounds'];
        $this->closeWeeklyPlanTask($task, 5);

        return $task;
    }

    public function endWeeklyPlanProductTask(mixed $task)
    {
        if ($task->productRecords->count() == 0) {
            throw new BadRequestError('La tarea no cuenta con tomas de rendimientos asociados');
        }

        $task->weighed_pounds = 0;
        $task->produced_boxes = 0;
        $task->produced_pallets = 0;
        $this->closeWeeklyPlanTask($task, 5);

        return $task;
    }

    public function closeWeeklyPlanTask(mixed $task, int $status)
    {
        $task->end_date = now();
        $task->status = $status;
        $task->save();
    }

    /**
     * Records can only be captured on lines of the given family that already have their capture fields configured.
     *
     * @return Collection<int, LineField>
     */
    #[Override]
    public function getCaptureLineFields(WeeklyPlanTask $task, CaptureType $captureType): Collection
    {
        $line = $task->performance?->line;

        if ($line?->capture_type !== $captureType) {
            throw new BadRequestError("La línea de la tarea no captura por {$captureType->unitLabel()}");
        }

        $lineFields = $line->lineFields()->with('captureField')->get();

        if ($lineFields->isEmpty()) {
            throw new BadRequestError('La línea no tiene campos de captura configurados');
        }

        if ($captureType === CaptureType::Product && ! $lineFields->contains(fn ($lineField) => $lineField->captureField->key === 'raw_material_id')) {
            throw new BadRequestError('La línea no tiene configurada la materia prima');
        }

        return $lineFields;
    }

    /**
     * Load a task with everything the production control export needs: line fields, SKU, client, packing recipe,
     * timeouts and the records of the line capture family, so the export runs without N+1 queries.
     */
    #[Override]
    public function getWeeklyPlanTaskForProductionControl(string $id): WeeklyPlanTask
    {
        $task = $this->getWeeklyPlanTaskById($id);

        $task->load([
            'performance.line.lineFields' => fn ($query) => $query->orderBy('order')->orderBy('id'),
            'performance.line.lineFields.captureField',
            'performance.sku.client',
            'performance.sku.packingMaterialItems' => fn ($query) => $query->orderBy('id'),
            'performance.sku.packingMaterialItems.item',
            'timeouts' => fn ($query) => $query->orderBy('start_date')->orderBy('id'),
            'timeouts.timeout',
            'performance.line.lineActivities.activity',
            'employees.lineActivity.activity',
            'employees.catalogPosition',
        ]);

        $captureType = $task->performance?->line?->capture_type;

        if ($captureType !== null) {
            $task->load([$captureType->recordsRelation() => fn ($query) => $query->orderBy('id')]);
        }

        if ($captureType === CaptureType::Product) {
            $task->grnRecords->load(['products' => fn ($query) => $query->orderBy('id'), 'products.rawMaterial', 'products.recipient']);
        }

        return $task;
    }

    /**
     * Move a task between statuses applying the given attributes, revalidating the status under a row lock.
     *
     * @param  callable(WeeklyPlanTask): array<string, mixed>  $attributes
     */
    private function transitionWeeklyPlanTask(string $id, int $fromStatus, int $toStatus, callable $attributes, string $errorMessage): WeeklyPlanTask
    {
        $task = $this->getWeeklyPlanTaskById($id);
        if ($task->status != $fromStatus) {
            throw new BadRequestError($errorMessage);
        }

        DB::transaction(function () use ($task, $fromStatus, $toStatus, $attributes, $errorMessage) {
            $lockedTask = WeeklyPlanTask::with('performance.sku')->lockForUpdate()->find($task->id);
            if ($lockedTask->status != $fromStatus) {
                throw new BadRequestError($errorMessage);
            }

            $lockedTask->forceFill([...$attributes($lockedTask), 'status' => $toStatus]);
            $lockedTask->save();
        });

        return $task->fresh(['performance.sku.client', 'performance.line', 'openTimeout'])
            ->loadSum('performanceRecords', 'net_weight')
            ->loadSum('lotRecords', 'trimmed_lbs')
            ->loadSum('productRecords', 'net_weight')
            ->loadSum('timeouts', 'duration_hours');
    }
}
