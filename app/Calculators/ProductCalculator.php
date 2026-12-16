<?php

namespace App\Calculators;

class ProductCalculator
{
    /**
     * Resolve the calculated fields of a product of a GRN: the net weight is the gross weight minus the tare of its
     * recipients (quantity times the recipient weight, zero without recipients). It is only calculated when it is
     * assigned to the line and the gross weight is present.
     *
     * @param  array<string, mixed>  $productValues  captured system values of the product
     * @param  float|null  $recipientWeight  current weight of the product recipient
     * @param  array<int, string>  $assignedKeys  keys assigned to the line
     * @return array{net_weight: ?float}
     */
    public function calculateProduct(array $productValues, ?float $recipientWeight, array $assignedKeys): array
    {
        $grossWeight = $productValues['gross_weight'] ?? null;

        if (! in_array('net_weight', $assignedKeys, true) || $grossWeight === null) {
            return ['net_weight' => null];
        }

        return ['net_weight' => (float) $grossWeight - $this->tare($productValues['recipient_qty'] ?? null, $recipientWeight)];
    }

    /**
     * Weight of the recipients of a product; zero when it has no recipients.
     */
    public function tare(mixed $recipientQty, ?float $recipientWeight): float
    {
        if ($recipientQty === null || $recipientWeight === null) {
            return 0.0;
        }

        return (float) $recipientQty * $recipientWeight;
    }

    /**
     * Resolve the calculated fields of a GRN: the balance is the intake minus the applied raw material. The GRN fields
     * are fixed by the model, so the balance does not depend on the line configuration.
     *
     * @param  array<string, mixed>  $grnValues  captured system values of the GRN
     * @return array{grn_balance: ?float}
     */
    public function calculateGrn(array $grnValues): array
    {
        $intakeLbs = $grnValues['intake_lbs'] ?? null;
        $appliedRawLbs = $grnValues['applied_raw_lbs'] ?? null;

        $grnBalance = $intakeLbs !== null && $appliedRawLbs !== null
            ? (float) $intakeLbs - (float) $appliedRawLbs
            : null;

        return ['grn_balance' => $grnBalance];
    }

    /**
     * Aggregate the products of a GRN: the trimmed pounds of the GRN are the sum of the net weight of its products
     * (null when no product has a value) and the recovery is that sum against the applied raw material. The rejected
     * pounds are captured when the GRN is closed, so they are not overwritten here; the rejection is them against the
     * applied raw material. Products no longer capture packed pounds, so that GRN column stays null.
     *
     * @param  array<int, array<string, mixed>>  $products  product columns already calculated
     * @return array{trimmed_lbs: ?float, packed_lbs: null, recovery_pct: ?float, rejection_pct: ?float}
     */
    public function aggregateGrn(array $products, ?float $appliedRawLbs, ?float $rejectedLbs = null): array
    {
        $trimmedLbs = $this->sum($products, 'net_weight');

        return [
            'trimmed_lbs' => $trimmedLbs,
            'packed_lbs' => null,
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
