<?php

namespace App\Http\Resources\WeeklyPlanTasks;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class WeeklyPlanTaskPackingMaterialItemResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<int, array<string, mixed>>
     */
    public function toArray(Request $request): array
    {
        $sku = $this->performance->sku;

        return $sku->packingMaterialItems->map(fn ($recipeItem) => [
            'quantity' => $this->boxes * $recipeItem->items_per_box,
            'lote' => '',
            'destination' => $this->performance->line->name,
            'packing_material_id' => $recipeItem->packing_material_id,
            'packing_material_name' => $recipeItem->item?->name,
            'packing_material_code' => $recipeItem->item?->code,
            'items_per_box' => $recipeItem->items_per_box,
        ])->all();
    }
}
