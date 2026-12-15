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
use App\Models\Recipient;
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

        return WeeklyPlanTaskProductRecord::with(['user', 'rawMaterial', 'recipient'])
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
        $calculated = $this->calculate($lineFields, $columns);
        $this->ensureProductIsValid($grnRecord, [...$columns, ...$calculated]);

        return DB::transaction(function () use ($grnRecord, $task, $columns, $calculated, $extraValues) {
            $product = WeeklyPlanTaskProductRecord::create([
                ...$columns,
                ...$calculated,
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
        $product = WeeklyPlanTaskProductRecord::with(['user', 'rawMaterial', 'recipient'])->find($id);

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
        $calculated = $this->calculate($lineFields, $columns);
        $this->ensureProductIsValid($grnRecord, [...$columns, ...$calculated], $product->id);

        DB::transaction(function () use ($product, $grnRecord, $columns, $calculated, $extraValues) {
            $product->update([
                ...$columns,
                ...$calculated,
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
     * The recipient and its quantity are sent together, the tare of the recipients can not exceed the gross weight,
     * and the net weight of all the products of the GRN can not exceed its applied raw material.
     *
     * @param  array<string, mixed>  $columns  system columns of the new or edited product, net weight included
     */
    private function ensureProductIsValid(WeeklyPlanTaskGrnRecord $grnRecord, array $columns, ?int $ignoredProductId = null): void
    {
        if (($columns['recipient_id'] ?? null) === null xor ($columns['recipient_qty'] ?? null) === null) {
            throw new BadRequestError('El recipiente y la cantidad de recipientes deben enviarse juntos');
        }

        $netWeight = $columns['net_weight'] ?? null;

        if ($netWeight !== null && $netWeight < 0) {
            throw new BadRequestError('La tara de los recipientes no puede superar el peso bruto');
        }

        $appliedRawLbs = $grnRecord->applied_raw_lbs;

        if ($appliedRawLbs === null) {
            return;
        }

        $otherProductsNetWeight = (float) $grnRecord->products()
            ->when($ignoredProductId, fn ($query) => $query->whereKeyNot($ignoredProductId))
            ->sum('net_weight');

        if ((float) $netWeight + $otherProductsNetWeight > (float) $appliedRawLbs) {
            throw new BadRequestError('El peso neto de los productos no puede superar la MP aplicada');
        }
    }

    /**
     * Resolve the net weight of the product with the current weight of its recipient; it is stored and does not change
     * if the recipient weight changes later, until the product is edited.
     *
     * @param  Collection<int, LineField>  $lineFields
     * @param  array<string, mixed>  $columns
     * @return array{net_weight: ?float}
     */
    private function calculate(Collection $lineFields, array $columns): array
    {
        $assignedKeys = $lineFields->map(fn (LineField $lineField) => $lineField->captureField->key)->all();
        $recipientId = $columns['recipient_id'] ?? null;
        $recipientWeight = $recipientId !== null ? Recipient::find($recipientId)?->weight : null;

        return $this->productCalculator->calculateProduct($columns, $recipientWeight !== null ? (float) $recipientWeight : null, $assignedKeys);
    }
}
