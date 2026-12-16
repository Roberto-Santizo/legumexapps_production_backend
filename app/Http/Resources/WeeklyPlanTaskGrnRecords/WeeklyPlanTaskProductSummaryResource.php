<?php

namespace App\Http\Resources\WeeklyPlanTaskGrnRecords;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @property array{totals: array<string, ?float>, byRawMaterial: array<int, array<string, mixed>>} $resource
 */
class WeeklyPlanTaskProductSummaryResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'totals' => array_map(fn (?float $value) => $this->roundOrNull($value), $this->resource['totals']),
            'byRawMaterial' => array_map(fn (array $row) => [
                'raw_material_id' => $row['raw_material_id'],
                'code' => $row['code'],
                'product_name' => $row['product_name'],
                'applied_raw_lbs' => $this->roundOrNull($row['applied_raw_lbs']),
                'trimmed_lbs' => $this->roundOrNull($row['trimmed_lbs']),
                'recovery_pct' => $this->roundOrNull($row['recovery_pct']),
                'rejected_lbs' => $this->roundOrNull($row['rejected_lbs']),
                'rejection_pct' => $this->roundOrNull($row['rejection_pct']),
                'packed_lbs' => $this->roundOrNull($row['packed_lbs']),
                'packed_recovery_pct' => $this->roundOrNull($row['packed_recovery_pct']),
            ], $this->resource['byRawMaterial']),
        ];
    }

    private function roundOrNull(?float $value): ?float
    {
        return $value !== null ? round($value, 2) : null;
    }
}
