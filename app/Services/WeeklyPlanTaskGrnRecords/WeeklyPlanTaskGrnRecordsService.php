<?php

namespace App\Services\WeeklyPlanTaskGrnRecords;

use App\Calculators\ProductCalculator;
use App\Calculators\ProductSummaryCalculator;
use App\Enums\CaptureType;
use App\Errors\BadRequestError;
use App\Errors\NotFoundError;
use App\Interfaces\WeeklyPlanTaskGrnRecords\WeeklyPlanTaskGrnRecordsServiceInterface;
use App\Interfaces\WeeklyPlanTasks\WeeklyPlanTasksServiceInterface;
use App\Models\LineField;
use App\Models\WeeklyPlanTask;
use App\Models\WeeklyPlanTaskGrnRecord;
use App\Models\WeeklyPlanTaskProductRecord;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Override;

class WeeklyPlanTaskGrnRecordsService implements WeeklyPlanTaskGrnRecordsServiceInterface
{
    private const RELATIONS = ['user', 'products.rawMaterial', 'products.user'];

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
            'products' => fn ($query) => $query->orderBy('created_at'),
            'products.rawMaterial',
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
        $lineFields = $this->weeklyPlanTasksService->getCaptureLineFields($task, CaptureType::Product);

        $columns = Arr::only($data['values'], WeeklyPlanTaskGrnRecord::SYSTEM_KEYS);
        $this->ensureGrnIsAvailable($task, $columns['grn'] ?? null);
        $this->ensureAppliedRawLbsWithinIntake($columns);

        return DB::transaction(fn () => WeeklyPlanTaskGrnRecord::create([
            ...$columns,
            ...$this->productCalculator->calculateGrn($columns, $this->assignedKeys($lineFields)),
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
        $this->ensureTaskInProgress($task);
        $lineFields = $this->weeklyPlanTasksService->getCaptureLineFields($task, CaptureType::Product);

        $columns = [
            ...$grnRecord->only(WeeklyPlanTaskGrnRecord::SYSTEM_KEYS),
            ...Arr::only($data['values'], WeeklyPlanTaskGrnRecord::SYSTEM_KEYS),
        ];
        $this->ensureGrnIsAvailable($task, $columns['grn'] ?? null, $grnRecord->id);
        $this->ensureAppliedRawLbsWithinIntake($columns);
        $this->ensureProductsWithinAppliedRawLbs($grnRecord->products->all(), $columns['applied_raw_lbs'] ?? null);

        DB::transaction(function () use ($grnRecord, $columns, $lineFields) {
            $grnRecord->update([
                ...$columns,
                ...$this->productCalculator->calculateGrn($columns, $this->assignedKeys($lineFields)),
            ]);

            $this->recalculateGrnRecord($grnRecord);
        });

        return true;
    }

    #[Override]
    public function deleteWeeklyPlanTaskGrnRecordById(string $id)
    {
        $grnRecord = $this->getWeeklyPlanTaskGrnRecordById($id);
        $this->ensureTaskInProgress($grnRecord->task);

        DB::transaction(fn () => $grnRecord->delete());

        return true;
    }

    #[Override]
    public function recalculateGrnRecord(WeeklyPlanTaskGrnRecord $grnRecord): void
    {
        $lineFields = $this->weeklyPlanTasksService->getCaptureLineFields($grnRecord->task, CaptureType::Product);
        $assignedKeys = $this->assignedKeys($lineFields);
        $appliedRawLbs = $grnRecord->applied_raw_lbs;

        $products = $grnRecord->products()->get()->map(function (WeeklyPlanTaskProductRecord $product) use ($appliedRawLbs, $assignedKeys) {
            $product->update($this->productCalculator->calculateProduct($product->only(WeeklyPlanTaskProductRecord::SYSTEM_KEYS), $appliedRawLbs, $assignedKeys));

            return $product->only(WeeklyPlanTaskProductRecord::SYSTEM_KEYS);
        });

        $grnRecord->update($this->productCalculator->aggregateGrn($products->all(), $appliedRawLbs));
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
     * GRN records can only be registered, modified or deleted while the task is in progress.
     */
    private function ensureTaskInProgress(WeeklyPlanTask $task): void
    {
        if ($task->status != WeeklyPlanTask::STATUS_IN_PROGRESS) {
            throw new BadRequestError('Solo se pueden registrar GRN en una tarea en progreso');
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
     * The trimmed plus rejected pounds of the products can not exceed the applied raw material of the GRN.
     *
     * @param  array<int, WeeklyPlanTaskProductRecord>  $products
     */
    private function ensureProductsWithinAppliedRawLbs(array $products, mixed $appliedRawLbs): void
    {
        if ($appliedRawLbs === null) {
            return;
        }

        $processedLbs = array_sum(array_map(
            fn (WeeklyPlanTaskProductRecord $product) => (float) $product->trimmed_lbs + (float) $product->rejected_lbs,
            $products
        ));

        if ($processedLbs > (float) $appliedRawLbs) {
            throw new BadRequestError('Las libras recortadas y el rechazo de los productos no pueden superar la MP aplicada');
        }
    }

    /**
     * @param  Collection<int, LineField>  $lineFields
     * @return array<int, string>
     */
    private function assignedKeys(Collection $lineFields): array
    {
        return $lineFields->map(fn (LineField $lineField) => $lineField->captureField->key)->all();
    }
}
