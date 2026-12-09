<?php

namespace App\Http\Resources\WeeklyPlanTasks;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Wraps one row of PackingMaterialReturnCalculator: the delivered item, its delivered quantity and the suggested
 * quantity to return.
 */
class WeeklyPlanTaskPackingMaterialReturnItemResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $item = $this->resource['item'];

        return [
            'pm_transaction_item_id' => $item->id,
            'lote' => $item->lote,
            'destination' => $item->destination,
            'packing_material_id' => $item->packing_material_id,
            'packing_material_name' => $item->packingMaterial?->name,
            'packing_material_code' => $item->packingMaterial?->code,
            'delivered_quantity' => $this->resource['delivered_quantity'],
            'quantity' => $this->resource['quantity'],
        ];
    }
}
