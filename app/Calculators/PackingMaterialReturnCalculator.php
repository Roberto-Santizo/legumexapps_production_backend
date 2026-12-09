<?php

namespace App\Calculators;

use App\Enums\PackingMaterialTransactionType;
use App\Models\PackingMaterialTransactionItem;
use App\Models\WeeklyPlanTask;

class PackingMaterialReturnCalculator
{
    /**
     * Suggest the packing material to return for the boxes the task did not produce. The total per material follows
     * the SKU recipe and is assigned to the delivered items from the last one delivered to the first, never exceeding
     * what each item delivered.
     *
     * Expects the task with performance.sku.packingMaterialItems.item, performance.line and
     * packingMaterialTransactions.items.packingMaterial loaded.
     *
     * @return array{missing_boxes: float, rows: array<int, array{item: PackingMaterialTransactionItem, delivered_quantity: float, quantity: float}>}
     */
    public function calculate(WeeklyPlanTask $task): array
    {
        $missingBoxes = max((float) $task->boxes - (float) ($task->produced_boxes ?? 0), 0.0);
        $presentation = (float) ($task->performance?->sku?->presentation ?? 0);

        /** @var array<int, float> $returnTotals */
        $returnTotals = [];
        foreach ($task->performance?->sku?->packingMaterialItems ?? [] as $recipeItem) {
            $lbsPerItem = (float) ($recipeItem->lbs_per_item ?? 0);
            $total = $lbsPerItem > 0 ? $missingBoxes * $presentation / $lbsPerItem : 0.0;

            $returnTotals[$recipeItem->packing_material_id] = ($returnTotals[$recipeItem->packing_material_id] ?? 0) + $total;
        }

        $returnTotals = array_map(fn (float $total): float => round($total, 2), $returnTotals);

        $deliveredItems = $task->packingMaterialTransactions
            ->filter(fn ($transaction): bool => $transaction->type === PackingMaterialTransactionType::Delivery)
            ->flatMap(fn ($transaction) => $transaction->items)
            ->sortByDesc('id')
            ->values();

        $remaining = $returnTotals;
        $rows = [];
        foreach ($deliveredItems as $item) {
            $deliveredQuantity = (float) $item->quantity;
            $available = $remaining[$item->packing_material_id] ?? 0.0;
            $quantity = round(min($available, $deliveredQuantity), 2);

            if (isset($remaining[$item->packing_material_id])) {
                $remaining[$item->packing_material_id] = $available - $quantity;
            }

            $rows[] = [
                'item' => $item,
                'delivered_quantity' => $deliveredQuantity,
                'quantity' => $quantity,
            ];
        }

        usort($rows, fn (array $a, array $b): int => $a['item']->id <=> $b['item']->id);

        return [
            'missing_boxes' => $missingBoxes,
            'rows' => $rows,
        ];
    }
}
