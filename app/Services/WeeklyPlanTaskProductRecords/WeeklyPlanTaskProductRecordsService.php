<?php

namespace App\Services\WeeklyPlanTaskProductRecords;

use App\Calculators\ProductCalculator;
use App\Enums\CaptureType;
use App\Errors\BadRequestError;
use App\Errors\NotFoundError;
use App\Interfaces\WeeklyPlanTaskGrnRecords\WeeklyPlanTaskGrnRecordsServiceInterface;
use App\Interfaces\WeeklyPlanTaskProductRecords\WeeklyPlanTaskProductRecordsServiceInterface;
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

class WeeklyPlanTaskProductRecordsService implements WeeklyPlanTaskProductRecordsServiceInterface
{
    public function __construct(
        private WeeklyPlanTaskGrnRecordsServiceInterface $weeklyPlanTaskGrnRecordsService,
        private WeeklyPlanTasksServiceInterface $weeklyPlanTasksService,
        private ProductCalculator $productCalculator,
    ) {}

    #[Override]
    public function getWeeklyPlanTaskProductRecords(Request $request)
    {
        $weeklyPlanTaskGrnRecordId = $request->query('weeklyPlanTaskGrnRecordId');

        if (! $weeklyPlanTaskGrnRecordId) {
            throw new BadRequestError('El id del registro GRN es obligatorio');
        }

        return WeeklyPlanTaskProductRecord::with(['user', 'rawMaterial'])
            ->where('weekly_plan_task_grn_record_id', $weeklyPlanTaskGrnRecordId)
            ->orderBy('created_at')
            ->get();
    }

    #[Override]
    public function createWeeklyPlanTaskProductRecord(array $data)
    {
        $grnRecord = $this->weeklyPlanTaskGrnRecordsService->getWeeklyPlanTaskGrnRecordById($data['weekly_plan_task_grn_record_id']);
        $task = $grnRecord->task;
        $this->ensureTaskInProgress($task);
        $lineFields = $this->weeklyPlanTasksService->getCaptureLineFields($task, CaptureType::Product);

        $columns = Arr::only($data['values'], WeeklyPlanTaskProductRecord::SYSTEM_KEYS);
        $extraValues = Arr::except($data['values'], WeeklyPlanTaskProductRecord::SYSTEM_KEYS);
        $this->ensureProductIsValid($grnRecord, $columns);

        return DB::transaction(function () use ($grnRecord, $task, $lineFields, $columns, $extraValues) {
            $product = WeeklyPlanTaskProductRecord::create([
                ...$columns,
                ...$this->calculate($lineFields, $columns, $grnRecord),
                'weekly_plan_task_grn_record_id' => $grnRecord->id,
                'weekly_plan_task_id' => $task->id,
                'user_id' => auth()->user()->id,
                'extra_values' => $extraValues ?: null,
            ]);

            $this->weeklyPlanTaskGrnRecordsService->recalculateGrnRecord($grnRecord);

            return $product;
        });
    }

    #[Override]
    public function getWeeklyPlanTaskProductRecordById(string $id)
    {
        $product = WeeklyPlanTaskProductRecord::with(['user', 'rawMaterial'])->find($id);

        if (! $product) {
            throw new NotFoundError('El registro de producto no existe');
        }

        return $product;
    }

    #[Override]
    public function updateWeeklyPlanTaskProductRecordById(array $data, string $id)
    {
        $product = $this->getWeeklyPlanTaskProductRecordById($id);
        $grnRecord = $product->grnRecord;
        $task = $product->task;
        $this->ensureTaskInProgress($task);
        $lineFields = $this->weeklyPlanTasksService->getCaptureLineFields($task, CaptureType::Product);

        $columns = [
            ...$product->only(WeeklyPlanTaskProductRecord::SYSTEM_KEYS),
            ...Arr::only($data['values'], WeeklyPlanTaskProductRecord::SYSTEM_KEYS),
        ];
        $extraValues = [
            ...($product->extra_values ?? []),
            ...Arr::except($data['values'], WeeklyPlanTaskProductRecord::SYSTEM_KEYS),
        ];
        $this->ensureProductIsValid($grnRecord, $columns, $product->id);

        DB::transaction(function () use ($product, $grnRecord, $lineFields, $columns, $extraValues) {
            $product->update([
                ...$columns,
                ...$this->calculate($lineFields, $columns, $grnRecord),
                'extra_values' => $extraValues ?: null,
            ]);

            $this->weeklyPlanTaskGrnRecordsService->recalculateGrnRecord($grnRecord);
        });

        return true;
    }

    #[Override]
    public function deleteWeeklyPlanTaskProductRecordById(string $id)
    {
        $product = $this->getWeeklyPlanTaskProductRecordById($id);
        $grnRecord = $product->grnRecord;
        $this->ensureTaskInProgress($product->task);

        DB::transaction(function () use ($product, $grnRecord) {
            $product->delete();

            $this->weeklyPlanTaskGrnRecordsService->recalculateGrnRecord($grnRecord);
        });

        return true;
    }

    /**
     * Products can only be registered, modified or deleted while the task is in progress.
     */
    private function ensureTaskInProgress(WeeklyPlanTask $task): void
    {
        if ($task->status != WeeklyPlanTask::STATUS_IN_PROGRESS) {
            throw new BadRequestError('Solo se pueden registrar productos en una tarea en progreso');
        }
    }

    /**
     * A raw material is registered once per GRN, the trimmed plus rejected pounds of all the products of the GRN can not
     * exceed its applied raw material, and the packed pounds can not exceed the trimmed pounds.
     *
     * @param  array<string, mixed>  $columns  system columns of the new or edited product
     */
    private function ensureProductIsValid(WeeklyPlanTaskGrnRecord $grnRecord, array $columns, ?int $ignoredProductId = null): void
    {
        $otherProducts = $grnRecord->products()
            ->when($ignoredProductId, fn ($query) => $query->whereKeyNot($ignoredProductId))
            ->get();

        $rawMaterialId = $columns['raw_material_id'] ?? null;

        if ($rawMaterialId !== null && $otherProducts->contains('raw_material_id', (int) $rawMaterialId)) {
            throw new BadRequestError('La materia prima ya está registrada en este GRN');
        }

        $appliedRawLbs = $grnRecord->applied_raw_lbs;

        if ($appliedRawLbs !== null) {
            $processedLbs = (float) ($columns['trimmed_lbs'] ?? 0) + (float) ($columns['rejected_lbs'] ?? 0)
                + (float) $otherProducts->sum(fn (WeeklyPlanTaskProductRecord $product) => (float) $product->trimmed_lbs + (float) $product->rejected_lbs);

            if ($processedLbs > (float) $appliedRawLbs) {
                throw new BadRequestError('Las libras recortadas y el rechazo de los productos no pueden superar la MP aplicada');
            }
        }

        $trimmedLbs = $columns['trimmed_lbs'] ?? null;
        $packedLbs = $columns['packed_lbs'] ?? null;

        if ($packedLbs !== null && $trimmedLbs !== null && (float) $packedLbs > (float) $trimmedLbs) {
            throw new BadRequestError('Lo empacado no puede superar las libras recortadas');
        }
    }

    /**
     * Resolve the percentages of the product against the applied raw material of its GRN.
     *
     * @param  Collection<int, LineField>  $lineFields
     * @param  array<string, mixed>  $columns
     * @return array{recovery_pct: ?float, rejection_pct: ?float}
     */
    private function calculate(Collection $lineFields, array $columns, WeeklyPlanTaskGrnRecord $grnRecord): array
    {
        $assignedKeys = $lineFields->map(fn (LineField $lineField) => $lineField->captureField->key)->all();

        return $this->productCalculator->calculateProduct($columns, $grnRecord->applied_raw_lbs, $assignedKeys);
    }
}
