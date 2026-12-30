<?php

namespace App\Services\PackingMaterialTransactions;

use App\Enums\PackingMaterialTransactionType;
use App\Errors\BadRequestError;
use App\Errors\NotFoundError;
use App\Interfaces\PackingMaterialTransactions\PackingMaterialTransactionsServiceInterface;
use App\Interfaces\WeeklyPlanTasks\WeeklyPlanTasksServiceInterface;
use App\Models\PackingMaterial;
use App\Models\PackingMaterialTransaction;
use App\Models\PackingMaterialTransactionItem;
use App\Models\WeeklyPlanTask;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Override;

class PackingMaterialTransactionsService implements PackingMaterialTransactionsServiceInterface
{
    public function __construct(private WeeklyPlanTasksServiceInterface $weeklyPlanTasksService) {}

    /**
     * Register a packing material delivery. When its task is pending delivery (status 1), any delivery it already had
     * is replaced by the new one.
     */
    #[Override]
    public function createPackingMaterialTransaction(array $data)
    {
        $items = $data['items'];
        $data['user_id'] = auth()->user()->id;
        unset($data['items']);

        $uploadedKeys = [];

        try {
            $data['responsable_signature'] = $uploadedKeys[] = $this->uploadSignature($data['responsable_signature']);
            $data['user_signature'] = $uploadedKeys[] = $this->uploadSignature($data['user_signature']);

            DB::transaction(function () use ($data, $items): void {
                $isDelivery = (int) $data['type'] === PackingMaterialTransactionType::Delivery->value;
                $task = $isDelivery && ! empty($data['weekly_plan_task_id'])
                    ? WeeklyPlanTask::lockForUpdate()->find($data['weekly_plan_task_id'])
                    : null;

                if ($task && (int) $task->status === WeeklyPlanTask::STATUS_PENDING_PACKING_MATERIAL) {
                    $this->weeklyPlanTasksService->deletePackingMaterialTransactionsByType($task, PackingMaterialTransactionType::Delivery);
                }

                $packingMaterialTransaction = PackingMaterialTransaction::create($data);

                foreach ($items as $item) {
                    $item['pm_transaction_id'] = $packingMaterialTransaction->id;
                    PackingMaterialTransactionItem::create($item);
                }

                if ($task) {
                    $task->status = WeeklyPlanTask::STATUS_PENDING_ASSIGNMENTS;
                    $task->save();
                }
            });
        } catch (\Throwable $th) {
            if ($uploadedKeys !== []) {
                Storage::disk('s3')->delete($uploadedKeys);
            }

            throw $th;
        }

        return null;
    }

    /**
     * Register the packing material returned for a finished task as a return transaction. Every returned
     * material/lot pair must have been delivered for the task and its total cannot exceed what was delivered.
     * Only one return is allowed per task; the check is repeated under the task row lock.
     *
     * @param  array{reference: string, responsable: string, observations?: ?string, responsable_signature: UploadedFile, user_signature: UploadedFile, items: array<int, array{quantity: float, lote: string, destination?: ?string, packing_material_id: int}>}  $data
     */
    #[Override]
    public function createPackingMaterialReturn(string $taskId, array $data)
    {
        $returnItems = $this->weeklyPlanTasksService->getPackingMaterialReturnItemsByTaskId($taskId);
        $items = $data['items'];

        $this->validateReturnItems($items, $returnItems['rows']);

        unset($data['items']);
        $data['type'] = PackingMaterialTransactionType::Return;
        $data['weekly_plan_task_id'] = (int) $taskId;
        $data['user_id'] = auth()->id();

        $uploadedKeys = [];

        try {
            $data['responsable_signature'] = $uploadedKeys[] = $this->uploadSignature($data['responsable_signature']);
            $data['user_signature'] = $uploadedKeys[] = $this->uploadSignature($data['user_signature']);

            DB::transaction(function () use ($data, $items, $taskId): void {
                WeeklyPlanTask::lockForUpdate()->find($taskId);

                $returnExists = PackingMaterialTransaction::where('weekly_plan_task_id', $taskId)
                    ->where('type', PackingMaterialTransactionType::Return)
                    ->exists();

                if ($returnExists) {
                    throw new BadRequestError('La tarea ya tiene una devolución de material de empaque registrada');
                }

                $packingMaterialTransaction = PackingMaterialTransaction::create($data);

                foreach ($items as $item) {
                    $item['pm_transaction_id'] = $packingMaterialTransaction->id;
                    PackingMaterialTransactionItem::create($item);
                }
            });
        } catch (\Throwable $th) {
            if ($uploadedKeys !== []) {
                Storage::disk('s3')->delete($uploadedKeys);
            }

            throw $th;
        }

        return null;
    }

    #[Override]
    public function getPackingMaterialTransactions(?string $limit, Request $request)
    {
        $query = PackingMaterialTransaction::query();

        if ($request->query('reference')) {
            $query->where('reference', 'LIKE', '%'.$request->query('reference').'%');
        }

        if ($request->query('responsable')) {
            $query->where('responsable', 'LIKE', '%'.$request->query('responsable').'%');
        }

        if ($request->filled('type')) {
            $query->where('type', $request->query('type'));
        }

        if ($limit) {
            return $query->paginate($limit);
        }

        return $query->get();
    }

    #[Override]
    public function getPackingMaterialTransactionById(string $id)
    {
        $packingMaterialTransaction = PackingMaterialTransaction::find($id);
        if (! $packingMaterialTransaction) {
            throw new NotFoundError('La transacción de material de empaque no existe');
        }

        return $packingMaterialTransaction;
    }

    #[Override]
    public function updatePackingMaterialTransactionById(array $data, string $id)
    {
        $packingMaterialTransaction = $this->getPackingMaterialTransactionById($id);
        $packingMaterialTransaction->update($data);

        return true;
    }

    #[Override]
    public function deletePackingMaterialTransactionById(string $id)
    {
        $packingMaterialTransaction = $this->getPackingMaterialTransactionById($id);

        DB::transaction(function () use ($packingMaterialTransaction): void {
            $packingMaterialTransaction->items()->delete();
            $packingMaterialTransaction->delete();
        });

        return true;
    }

    /**
     * Check every returned item against the items delivered for the task, summing by material/lot pair, and throw a
     * single error with one message per invalid item.
     *
     * @param  array<int, array{quantity: float, lote: string, packing_material_id: int}>  $items
     * @param  array<int, array{item: PackingMaterialTransactionItem, delivered_quantity: float, quantity: float}>  $deliveredRows
     */
    private function validateReturnItems(array $items, array $deliveredRows): void
    {
        $pairKey = fn (int|string $packingMaterialId, string $lote): string => $packingMaterialId.'|'.$lote;

        /** @var array<string, float> $deliveredByPair */
        $deliveredByPair = [];
        foreach ($deliveredRows as $row) {
            $key = $pairKey($row['item']->packing_material_id, $row['item']->lote);
            $deliveredByPair[$key] = ($deliveredByPair[$key] ?? 0) + $row['delivered_quantity'];
        }

        /** @var array<string, float> $returnedByPair */
        $returnedByPair = [];
        foreach ($items as $item) {
            $key = $pairKey($item['packing_material_id'], $item['lote']);
            $returnedByPair[$key] = ($returnedByPair[$key] ?? 0) + (float) $item['quantity'];
        }

        $codes = PackingMaterial::whereIn('id', array_column($items, 'packing_material_id'))->pluck('code', 'id');

        $errors = [];
        $reportedPairs = [];
        foreach ($items as $index => $item) {
            $line = $index + 1;
            $key = $pairKey($item['packing_material_id'], $item['lote']);
            $code = $codes[$item['packing_material_id']] ?? $item['packing_material_id'];

            if (! isset($deliveredByPair[$key])) {
                $errors[] = "Item {$line}: el material {$code} con lote {$item['lote']} no fue entregado para esta tarea";

                continue;
            }

            if (! isset($reportedPairs[$key]) && $returnedByPair[$key] > $deliveredByPair[$key]) {
                $reportedPairs[$key] = true;
                $errors[] = "Item {$line}: la cantidad a devolver ({$returnedByPair[$key]}) supera lo entregado ({$deliveredByPair[$key]}) para el material {$code} lote {$item['lote']}";
            }
        }

        if ($errors !== []) {
            throw new BadRequestError(implode(PHP_EOL, $errors));
        }
    }

    /**
     * Upload a signature image to S3 with public visibility and return its key.
     */
    private function uploadSignature(UploadedFile $signature): string
    {
        return Storage::disk('s3')->putFileAs(
            'packing-material-transactions/signatures',
            $signature,
            Str::uuid().'.png',
            ['visibility' => 'public'],
        );
    }
}
