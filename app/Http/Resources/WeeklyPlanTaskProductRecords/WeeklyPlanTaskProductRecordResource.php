<?php

namespace App\Http\Resources\WeeklyPlanTaskProductRecords;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class WeeklyPlanTaskProductRecordResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'weekly_plan_task_grn_record_id' => $this->weekly_plan_task_grn_record_id,
            'weekly_plan_task_id' => $this->weekly_plan_task_id,
            'raw_material_id' => $this->raw_material_id,
            'raw_material_code' => $this->rawMaterial?->code,
            'raw_material_name' => $this->rawMaterial?->product_name,
            'gross_weight' => $this->roundOrNull($this->gross_weight),
            'recipient_id' => $this->recipient_id,
            'recipient_name' => $this->recipient?->name,
            'recipient_weight' => $this->recipient ? (float) $this->recipient->weight : null,
            'recipient_qty' => $this->recipient_qty,
            'net_weight' => $this->roundOrNull($this->net_weight),
            'extra_values' => (object) ($this->extra_values ?? []),
            'user_id' => $this->user_id,
            'user_name' => $this->user->name,
            'created_at' => $this->created_at->format('d-m-Y H:i'),
            'updated_at' => $this->updated_at->format('d-m-Y H:i'),
        ];
    }

    private function roundOrNull(?float $value): ?float
    {
        return $value !== null ? round($value, 2) : null;
    }
}
