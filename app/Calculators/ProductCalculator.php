<?php

namespace App\Calculators;

class ProductCalculator
{
    /**
     * Resolve the calculated fields of a product of a GRN; a percentage is only calculated when it is assigned to the line,
     * its input is present and the applied raw material of the GRN is greater than zero. Percentages use a 0-100 scale.
     *
     * @param  array<string, mixed>  $productValues  captured system values of the product
     * @param  array<int, string>  $assignedKeys  keys assigned to the line
     * @return array{recovery_pct: ?float, rejection_pct: ?float}
     */
    public function calculateProduct(array $productValues, ?float $appliedRawLbs, array $assignedKeys): array
    {
        $trimmedLbs = $productValues['trimmed_lbs'] ?? null;
        $rejectedLbs = $productValues['rejected_lbs'] ?? null;

        return [
            'recovery_pct' => in_array('recovery_pct', $assignedKeys, true) ? $this->percentage($trimmedLbs, $appliedRawLbs) : null,
            'rejection_pct' => in_array('rejection_pct', $assignedKeys, true) ? $this->percentage($rejectedLbs, $appliedRawLbs) : null,
        ];
    }

    /**
     * Resolve the calculated fields of a GRN: the balance is the intake minus the applied raw material.
     *
     * @param  array<string, mixed>  $grnValues  captured system values of the GRN
     * @param  array<int, string>  $assignedKeys  keys assigned to the line
     * @return array{grn_balance: ?float}
     */
    public function calculateGrn(array $grnValues, array $assignedKeys): array
    {
        $intakeLbs = $grnValues['intake_lbs'] ?? null;
        $appliedRawLbs = $grnValues['applied_raw_lbs'] ?? null;

        $grnBalance = in_array('grn_balance', $assignedKeys, true) && $intakeLbs !== null && $appliedRawLbs !== null
            ? (float) $intakeLbs - (float) $appliedRawLbs
            : null;

        return ['grn_balance' => $grnBalance];
    }

    /**
     * Aggregate the products of a GRN: sums of their pounds (null when no product has a value) and percentages
     * of those sums against the applied raw material of the GRN.
     *
     * @param  array<int, array<string, mixed>>  $products  product columns already calculated
     * @return array{trimmed_lbs: ?float, rejected_lbs: ?float, packed_lbs: ?float, recovery_pct: ?float, rejection_pct: ?float}
     */
    public function aggregateGrn(array $products, ?float $appliedRawLbs): array
    {
        $trimmedLbs = $this->sum($products, 'trimmed_lbs');
        $rejectedLbs = $this->sum($products, 'rejected_lbs');

        return [
            'trimmed_lbs' => $trimmedLbs,
            'rejected_lbs' => $rejectedLbs,
            'packed_lbs' => $this->sum($products, 'packed_lbs'),
            'recovery_pct' => $this->percentage($trimmedLbs, $appliedRawLbs),
            'rejection_pct' => $this->percentage($rejectedLbs, $appliedRawLbs),
        ];
    }

    /**
     * @param  array<int, array<string, mixed>>  $products
     */
    private function sum(array $products, string $key): ?float
    {
        $values = array_filter(array_column($products, $key), fn (mixed $value): bool => $value !== null);

        return $values === [] ? null : (float) array_sum($values);
    }

    private function percentage(mixed $value, mixed $total): ?float
    {
        if ($value === null || $total === null || (float) $total <= 0) {
            return null;
        }

        return (float) $value / (float) $total * 100;
    }
}
