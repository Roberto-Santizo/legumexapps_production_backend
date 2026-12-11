<?php

namespace App\Calculators;

use App\Models\WeeklyPlanTaskGrnRecord;
use App\Models\WeeklyPlanTaskProductRecord;
use Illuminate\Support\Collection;

class ProductSummaryCalculator
{
    /**
     * Summarize the GRN records of a product task: the TOTAL row of the GRN table and the production by raw material.
     * The applied raw material of each GRN is split among its products proportionally to their trimmed pounds,
     * or in equal parts when the GRN has no trimmed pounds. Percentages use a 0-100 scale.
     *
     * @param  Collection<int, WeeklyPlanTaskGrnRecord>  $grnRecords  with products.rawMaterial
     * @return array{totals: array<string, ?float>, byRawMaterial: array<int, array<string, mixed>>}
     */
    public function summarize(Collection $grnRecords): array
    {
        return [
            'totals' => $this->totals($grnRecords),
            'byRawMaterial' => $this->byRawMaterial($grnRecords),
        ];
    }

    /**
     * @param  Collection<int, WeeklyPlanTaskGrnRecord>  $grnRecords
     * @return array<string, ?float>
     */
    private function totals(Collection $grnRecords): array
    {
        $totals = [];

        foreach (['intake_lbs', 'applied_raw_lbs', 'trimmed_lbs', 'rejected_lbs', 'packed_lbs'] as $column) {
            $totals[$column] = $this->sum($grnRecords->pluck($column));
        }

        $totals['recovery_pct'] = $this->percentage($totals['trimmed_lbs'], $totals['applied_raw_lbs']);
        $totals['rejection_pct'] = $this->percentage($totals['rejected_lbs'], $totals['applied_raw_lbs']);

        return $totals;
    }

    /**
     * Production grouped by raw material, only the raw materials with products, ordered by product name.
     *
     * @param  Collection<int, WeeklyPlanTaskGrnRecord>  $grnRecords
     * @return array<int, array<string, mixed>>
     */
    private function byRawMaterial(Collection $grnRecords): array
    {
        $rows = $grnRecords->flatMap(fn (WeeklyPlanTaskGrnRecord $grnRecord) => $this->allocate($grnRecord));

        return $rows
            ->groupBy(fn (array $row) => $row['product']->raw_material_id)
            ->map(function (Collection $rawMaterialRows) {
                $rawMaterial = $rawMaterialRows->first()['product']->rawMaterial;
                $products = $rawMaterialRows->pluck('product');

                $appliedRawLbs = (float) $rawMaterialRows->sum('applied_raw_lbs');
                $trimmedLbs = $this->sum($products->pluck('trimmed_lbs'));
                $rejectedLbs = $this->sum($products->pluck('rejected_lbs'));
                $packedLbs = $this->sum($products->pluck('packed_lbs'));

                return [
                    'raw_material_id' => $rawMaterial?->id,
                    'code' => $rawMaterial?->code,
                    'product_name' => $rawMaterial?->product_name,
                    'applied_raw_lbs' => $appliedRawLbs,
                    'trimmed_lbs' => $trimmedLbs,
                    'recovery_pct' => $this->percentage($trimmedLbs, $appliedRawLbs),
                    'rejected_lbs' => $rejectedLbs,
                    'rejection_pct' => $this->percentage($rejectedLbs, $appliedRawLbs),
                    'packed_lbs' => $packedLbs,
                    'packed_recovery_pct' => $this->percentage($packedLbs, $trimmedLbs),
                ];
            })
            ->sortBy('product_name')
            ->values()
            ->all();
    }

    /**
     * Applied raw material assigned to each product of a GRN.
     *
     * @return Collection<int, array{product: WeeklyPlanTaskProductRecord, applied_raw_lbs: float}>
     */
    private function allocate(WeeklyPlanTaskGrnRecord $grnRecord): Collection
    {
        $products = $grnRecord->products;
        $appliedRawLbs = (float) ($grnRecord->applied_raw_lbs ?? 0);
        $trimmedLbs = (float) $products->sum(fn (WeeklyPlanTaskProductRecord $product) => (float) ($product->trimmed_lbs ?? 0));

        return $products->map(fn (WeeklyPlanTaskProductRecord $product) => [
            'product' => $product,
            'applied_raw_lbs' => $trimmedLbs > 0
                ? $appliedRawLbs * (float) ($product->trimmed_lbs ?? 0) / $trimmedLbs
                : $appliedRawLbs / $products->count(),
        ]);
    }

    /**
     * Sum ignoring nulls; null when every value is null.
     *
     * @param  Collection<int, mixed>  $values
     */
    private function sum(Collection $values): ?float
    {
        $values = $values->reject(fn (mixed $value) => $value === null);

        return $values->isEmpty() ? null : (float) $values->sum(fn (mixed $value) => (float) $value);
    }

    private function percentage(?float $value, ?float $total): ?float
    {
        if ($value === null || ! $total) {
            return null;
        }

        return $value / $total * 100;
    }
}
