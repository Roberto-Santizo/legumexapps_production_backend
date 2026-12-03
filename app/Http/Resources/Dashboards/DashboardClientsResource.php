<?php

namespace App\Http\Resources\Dashboards;

use App\Calculators\DashboardMetricsCalculator;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Collection;

/**
 * Production per client and SKU. Resource: Collection<int, WeeklyPlanTask>.
 */
class DashboardClientsResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<int, array<string, mixed>>
     */
    public function toArray(Request $request): array
    {
        $calculator = new DashboardMetricsCalculator;

        return $this->resource
            ->groupBy(fn ($task) => $task->performance->sku->client_id)
            ->map(function (Collection $clientTasks) use ($calculator) {
                $client = $clientTasks->first()->performance->sku->client;

                return [
                    'client_id' => $client?->id,
                    'client_name' => $client?->name,
                    ...$calculator->productionTotals($clientTasks),
                    'skus' => $this->buildSkus($clientTasks, $calculator),
                ];
            })
            ->sortByDesc('produced_boxes')
            ->values()
            ->all();
    }

    /**
     * Production of each SKU of a client, most produced first.
     *
     * @return array<int, array<string, mixed>>
     */
    private function buildSkus(Collection $clientTasks, DashboardMetricsCalculator $calculator): array
    {
        return $clientTasks
            ->groupBy(fn ($task) => $task->performance->sku->id)
            ->map(function (Collection $skuTasks) use ($calculator) {
                $sku = $skuTasks->first()->performance->sku;

                return [
                    'sku_id' => $sku->id,
                    'sku_code' => $sku->code,
                    'product_name' => $sku->product_name,
                    ...$calculator->productionTotals($skuTasks),
                ];
            })
            ->sortByDesc('produced_boxes')
            ->values()
            ->all();
    }
}
