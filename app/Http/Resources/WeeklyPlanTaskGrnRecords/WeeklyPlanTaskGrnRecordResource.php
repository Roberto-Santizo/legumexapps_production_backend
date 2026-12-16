<?php

namespace App\Http\Resources\WeeklyPlanTaskGrnRecords;

use App\Http\Resources\WeeklyPlanTaskProductRecords\WeeklyPlanTaskProductRecordResource;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class WeeklyPlanTaskGrnRecordResource extends JsonResource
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
            'weekly_plan_task_id' => $this->weekly_plan_task_id,
            'entry_date' => $this->entry_date?->format('Y-m-d'),
            'grn' => $this->grn,
            'intake_lbs' => $this->roundOrNull($this->intake_lbs),
            'applied_raw_lbs' => $this->roundOrNull($this->applied_raw_lbs),
            'grn_balance' => $this->roundOrNull($this->grn_balance),
            'trimmed_lbs' => $this->roundOrNull($this->trimmed_lbs),
            'rejected_lbs' => $this->roundOrNull($this->rejected_lbs),
            'packed_lbs' => $this->roundOrNull($this->packed_lbs),
            'recovery_pct' => $this->roundOrNull($this->recovery_pct),
            'rejection_pct' => $this->roundOrNull($this->rejection_pct),
            'observations' => $this->observations,
            'is_closed' => $this->isClosed(),
            'closed_at' => $this->closed_at?->format('d-m-Y H:i'),
            'closed_by' => $this->closed_by,
            'closed_by_name' => $this->closedBy?->name,
            'start_time' => $this->created_at->format('H:i'),
            'user_id' => $this->user_id,
            'user_name' => $this->user->name,
            'products' => WeeklyPlanTaskProductRecordResource::collection($this->products),
            'created_at' => $this->created_at->format('d-m-Y H:i'),
            'updated_at' => $this->updated_at->format('d-m-Y H:i'),
        ];
    }

    private function roundOrNull(?float $value): ?float
    {
        return $value !== null ? round($value, 2) : null;
    }
}
