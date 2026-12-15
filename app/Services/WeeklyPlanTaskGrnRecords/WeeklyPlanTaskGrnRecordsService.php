<?php

namespace App\Services\WeeklyPlanTaskGrnRecords;

use App\Calculators\ProductCalculator;
use App\Calculators\ProductSummaryCalculator;
use App\Enums\CaptureType;
use App\Errors\BadRequestError;
use App\Errors\ForbiddenError;
use App\Errors\NotFoundError;
use App\Interfaces\WeeklyPlanTaskGrnRecords\WeeklyPlanTaskGrnRecordsServiceInterface;
use App\Interfaces\WeeklyPlanTasks\WeeklyPlanTasksServiceInterface;
use App\Models\WeeklyPlanTask;
use App\Models\WeeklyPlanTaskGrnRecord;
use App\Models\WeeklyPlanTaskProductRecord;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Override;

class WeeklyPlanTaskGrnRecordsService implements WeeklyPlanTaskGrnRecordsServiceInterface
{
    private const RELATIONS = ['user', 'closedBy', 'products.rawMaterial', 'products.recipient', 'products.user'];

    public function __construct(
        private WeeklyPlanTasksServiceInterface $weeklyPlanTasksService,
        private ProductCalculator $productCalculator,
        private ProductSummaryCalculator $productSummaryCalculator,
    ) {}

    #[Override]
    public function getWeeklyPlanTaskGrnRecords(Request $request)
    {
        $weeklyPlanTaskId = $request->query('weeklyPlanTaskId');

        if (! $weeklyPlanTaskId) {
            throw new BadRequestError('El id de la tarea del plan semanal es obligatorio');
        }

        return WeeklyPlanTaskGrnRecord::with([
            'user',
            'closedBy',
            'products' => fn ($query) => $query->orderBy('created_at'),
            'products.rawMaterial',
            'products.recipient',
            'products.user',
        ])
            ->where('weekly_plan_task_id', $weeklyPlanTaskId)
            ->orderBy('created_at')
            ->get();
    }

    #[Override]
    public function createWeeklyPlanTaskGrnRecord(array $data)
    {
        $task = $this->weeklyPlanTasksService->getWeeklyPlanTaskById($data['weekly_plan_task_id']);
        $this->ensureTaskInProgress($task);
        $this->weeklyPlanTasksService->getCaptureLineFields($task, CaptureType::Product);

        $columns = Arr::only($data, WeeklyPlanTaskGrnRecord::SYSTEM_KEYS);
        $this->ensureGrnIsAvailable($task, $columns['grn'] ?? null);
        $this->ensureAppliedRawLbsWithinIntake($columns);

        return DB::transaction(fn () => WeeklyPlanTaskGrnRecord::create([
            ...$columns,
            ...$this->productCalculator->calculateGrn($columns),
            'weekly_plan_task_id' => $task->id,
            'user_id' => auth()->user()->id,
        ]));
    }

    #[Override]
    public function getWeeklyPlanTaskGrnRecordById(string $id)
    {
        $grnRecord = WeeklyPlanTaskGrnRecord::with(self::RELATIONS)->find($id);

        if (! $grnRecord) {
            throw new NotFoundError('El registro GRN no existe');
        }

        return $grnRecord;
    }

    #[Override]
    public function updateWeeklyPlanTaskGrnRecordById(array $data, string $id)
    {
        $grnRecord = $this->getWeeklyPlanTaskGrnRecordById($id);
        $task = $grnRecord->task;
        $this->ensureCanModify($grnRecord);
        $this->weeklyPlanTasksService->getCaptureLineFields($task, CaptureType::Product);

        if (! $grnRecord->isClosed() && Arr::hasAny($data, WeeklyPlanTaskGrnRecord::CLOSING_KEYS)) {
            throw new BadRequestError('La MP aplicada y el rechazo se capturan al cerrar el GRN');
        }

        $keys = [...WeeklyPlanTaskGrnRecord::SYSTEM_KEYS, ...WeeklyPlanTaskGrnRecord::CLOSING_KEYS];
        $columns = [
            ...$grnRecord->only($keys),
            ...Arr::only($data, $keys),
        ];
        $this->ensureGrnIsAvailable($task, $columns['grn'] ?? null, $grnRecord->id);
        $this->ensureAppliedRawLbsWithinIntake($columns);
        $this->ensureRejectedWithinAppliedRawLbs($columns);
        $this->ensureProductsWithinAppliedRawLbs($grnRecord->products->all(), $columns['applied_raw_lbs'] ?? null);

        DB::transaction(function () use ($grnRecord, $columns) {
            $grnRecord->update([
                ...$columns,
                ...$this->productCalculator->calculateGrn($columns),
            ]);

            $this->recalculateGrnRecord($grnRecord);
        });

        return true;
    }

    #[Override]
    public function deleteWeeklyPlanTaskGrnRecordById(string $id)
    {
        $grnRecord = $this->getWeeklyPlanTaskGrnRecordById($id);
        $this->ensureCanModify($grnRecord);

        DB::transaction(fn () => $grnRecord->delete());

        return true;
    }

    #[Override]
    public function closeWeeklyPlanTaskGrnRecordById(array $data, string $id)
    {
        $grnRecord = $this->getWeeklyPlanTaskGrnRecordById($id);

        if ($grnRecord->isClosed()) {
            throw new BadRequestError('El registro GRN ya está cerrado');
        }

        $this->ensureTaskInProgress($grnRecord->task);

        $columns = [
            ...$grnRecord->only(WeeklyPlanTaskGrnRecord::SYSTEM_KEYS),
            ...Arr::only($data, WeeklyPlanTaskGrnRecord::CLOSING_KEYS),
        ];
        $this->ensureAppliedRawLbsWithinIntake($columns);
        $this->ensureRejectedWithinAppliedRawLbs($columns);
        $this->ensureProductsWithinAppliedRawLbs($grnRecord->products->all(), $columns['applied_raw_lbs']);

        DB::transaction(function () use ($grnRecord, $columns) {
            $grnRecord->update([
                'applied_raw_lbs' => $columns['applied_raw_lbs'],
                'rejected_lbs' => $columns['rejected_lbs'],
                ...$this->productCalculator->calculateGrn($columns),
                'closed_at' => now(),
                'closed_by' => auth()->user()->id,
            ]);

            $this->recalculateGrnRecord($grnRecord);
        });

        return $grnRecord->refresh()->load(self::RELATIONS);
    }

    #[Override]
    public function ensureCanModify(WeeklyPlanTaskGrnRecord $grnRecord): void
    {
        if (! $grnRecord->isClosed()) {
            if (! auth()->user()->hasAnyPermission('weekly-plan-tasks.execute')) {
                throw new ForbiddenError('No tiene permisos para acceder a este recurso');
            }

            $this->ensureTaskInProgress($grnRecord->task);

            return;
        }

        if (! auth()->user()->hasAnyPermission('weekly-plan-task-grn-records.update')) {
            throw new ForbiddenError('El registro GRN está cerrado, no tiene permisos para modificarlo');
        }
    }

    #[Override]
    public function recalculateGrnRecord(WeeklyPlanTaskGrnRecord $grnRecord): void
    {
        $products = $grnRecord->products()->get()->map(fn (WeeklyPlanTaskProductRecord $product) => $product->only(WeeklyPlanTaskProductRecord::SYSTEM_KEYS));

        $grnRecord->update($this->productCalculator->aggregateGrn($products->all(), $grnRecord->applied_raw_lbs, $grnRecord->rejected_lbs));
    }

    #[Override]
    public function getWeeklyPlanTaskProductSummary(string $id): array
    {
        $task = $this->weeklyPlanTasksService->getWeeklyPlanTaskById($id);
        $task->loadMissing('performance.line');

        if ($task->performance?->line?->capture_type !== CaptureType::Product) {
            throw new BadRequestError('La línea de la tarea no captura por producto');
        }

        $grnRecords = $task->grnRecords()
            ->with('products.rawMaterial')
            ->orderBy('created_at')
            ->get();

        return $this->productSummaryCalculator->summarize($grnRecords);
    }

    /**
     * GRN records and their products can only be registered, modified or deleted while the task is in progress.
     */
    private function ensureTaskInProgress(WeeklyPlanTask $task): void
    {
        if ($task->status != WeeklyPlanTask::STATUS_IN_PROGRESS) {
            throw new BadRequestError('Solo se pueden registrar GRN y productos en una tarea en progreso');
        }
    }

    /**
     * A GRN can only be registered once per task; records without GRN are not restricted.
     */
    private function ensureGrnIsAvailable(WeeklyPlanTask $task, ?string $grn, ?int $ignoredRecordId = null): void
    {
        if ($grn === null) {
            return;
        }

        $isTaken = $task->grnRecords()
            ->where('grn', $grn)
            ->when($ignoredRecordId, fn ($query) => $query->whereKeyNot($ignoredRecordId))
            ->exists();

        if ($isTaken) {
            throw new BadRequestError('El GRN ya está registrado en esta tarea');
        }
    }

    /**
     * @param  array<string, mixed>  $columns
     */
    private function ensureAppliedRawLbsWithinIntake(array $columns): void
    {
        $intakeLbs = $columns['intake_lbs'] ?? null;
        $appliedRawLbs = $columns['applied_raw_lbs'] ?? null;

        if ($intakeLbs !== null && $appliedRawLbs !== null && (float) $appliedRawLbs > (float) $intakeLbs) {
            throw new BadRequestError('La MP aplicada no puede superar el peso de ingreso');
        }
    }

    /**
     * @param  array<string, mixed>  $columns
     */
    private function ensureRejectedWithinAppliedRawLbs(array $columns): void
    {
        $appliedRawLbs = $columns['applied_raw_lbs'] ?? null;
        $rejectedLbs = $columns['rejected_lbs'] ?? null;

        if ($appliedRawLbs !== null && $rejectedLbs !== null && (float) $rejectedLbs > (float) $appliedRawLbs) {
            throw new BadRequestError('El rechazo no puede superar la MP aplicada');
        }
    }

    /**
     * The net weight of the products can not exceed the applied raw material of the GRN.
     *
     * @param  array<int, WeeklyPlanTaskProductRecord>  $products
     */
    private function ensureProductsWithinAppliedRawLbs(array $products, mixed $appliedRawLbs): void
    {
        if ($appliedRawLbs === null) {
            return;
        }

        $processedLbs = array_sum(array_map(
            fn (WeeklyPlanTaskProductRecord $product) => (float) $product->net_weight,
            $products
        ));

        if ($processedLbs > (float) $appliedRawLbs) {
            throw new BadRequestError('El peso neto de los productos no puede superar la MP aplicada');
        }
    }
}
