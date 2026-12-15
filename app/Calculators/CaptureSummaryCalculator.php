<?php

namespace App\Calculators;

use App\Enums\CaptureType;
use App\Models\WeeklyPlanTask;
use App\Models\WeeklyPlanTaskGrnRecord;
use App\Models\WeeklyPlanTaskLotRecord;
use App\Models\WeeklyPlanTaskPerformanceRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;

class CaptureSummaryCalculator
{
    /**
     * Label used for groups whose key is null.
     */
    public const EMPTY_GROUP_LABEL = '(sin valor)';

    public function __construct(private ProductSummaryCalculator $productSummaryCalculator) {}

    /**
     * Summarize pallet records: column totals, weighted difference percentage and groups by record status.
     *
     * @param  Collection<int, WeeklyPlanTaskPerformanceRecord>  $records
     * @param  Collection<int, WeeklyPlanTask>  $tasks  tasks in scope, with performance.sku and performance.line
     * @return array<string, mixed>
     */
    public function pallet(Collection $records, Collection $tasks): array
    {
        return $this->summarize(
            captureType: CaptureType::Pallet,
            records: $records,
            tasks: $tasks,
            totalColumns: ['boxes', 'liters', 'scale_weight', 'tare', 'net_weight', 'ticket_weight', 'difference'],
            producedColumn: 'net_weight',
            producedKey: 'net_weight',
            percentages: ['difference_pct' => ['difference', 'ticket_weight']],
            groupKey: 'status',
            groupColumns: ['net_weight'],
            groupPercentages: [],
        );
    }

    /**
     * Summarize lot records: column totals, weighted recovery and overripe percentages and groups by lot.
     *
     * @param  Collection<int, WeeklyPlanTaskLotRecord>  $records
     * @param  Collection<int, WeeklyPlanTask>  $tasks  tasks in scope, with performance.sku and performance.line
     * @return array<string, mixed>
     */
    public function lot(Collection $records, Collection $tasks): array
    {
        return $this->summarize(
            captureType: CaptureType::Lot,
            records: $records,
            tasks: $tasks,
            totalColumns: ['intake_lbs', 'applied_raw_lbs', 'trimmed_lbs', 'overripe_lbs', 'grn_balance'],
            producedColumn: 'trimmed_lbs',
            producedKey: 'produced_lbs',
            percentages: [
                'recovery_pct' => ['trimmed_lbs', 'applied_raw_lbs'],
                'overripe_pct' => ['overripe_lbs', 'applied_raw_lbs'],
            ],
            groupKey: 'lot',
            groupColumns: ['applied_raw_lbs', 'trimmed_lbs'],
            groupPercentages: ['recovery_pct' => ['trimmed_lbs', 'applied_raw_lbs']],
        );
    }

    /**
     * Summarize GRN records: totals and weighted recovery and rejection percentages from the GRN columns (trimmed = net
     * weight of products, rejected = captured when the GRN is closed), the count of closed GRN records, and groups by raw
     * material from ProductSummaryCalculator without the rejected and packed columns, which only exist per GRN.
     *
     * @param  Collection<int, WeeklyPlanTaskGrnRecord>  $records  with products.rawMaterial
     * @param  Collection<int, WeeklyPlanTask>  $tasks  tasks in scope, with performance.sku and performance.line
     * @return array<string, mixed>
     */
    public function product(Collection $records, Collection $tasks): array
    {
        $groups = array_map(
            fn (array $group) => Arr::only($group, ['raw_material_id', 'code', 'product_name', 'applied_raw_lbs', 'trimmed_lbs', 'recovery_pct']),
            $this->productSummaryCalculator->summarize($records)['byRawMaterial'],
        );

        $summary = $this->summarize(
            captureType: CaptureType::Product,
            records: $records,
            tasks: $tasks,
            totalColumns: ['intake_lbs', 'applied_raw_lbs', 'trimmed_lbs', 'rejected_lbs', 'grn_balance'],
            producedColumn: 'trimmed_lbs',
            producedKey: 'produced_lbs',
            percentages: [
                'recovery_pct' => ['trimmed_lbs', 'applied_raw_lbs'],
                'rejection_pct' => ['rejected_lbs', 'applied_raw_lbs'],
            ],
            groupKey: 'raw_material',
            groupColumns: [],
            groupPercentages: [],
            groups: $groups,
        );

        $summary['closed_records_count'] = $records->filter(fn (WeeklyPlanTaskGrnRecord $record) => $record->isClosed())->count();

        return $summary;
    }

    /**
     * Build the summary shared by the three capture families.
     *
     * @param  Collection<int, Model>  $records
     * @param  Collection<int, WeeklyPlanTask>  $tasks
     * @param  array<int, string>  $totalColumns
     * @param  string  $producedKey  output key of the produced column sum, net_weight or produced_lbs
     * @param  array<string, array{0: string, 1: string}>  $percentages  name => [numerator column, denominator column]
     * @param  array<int, string>  $groupColumns
     * @param  array<string, array{0: string, 1: string}>  $groupPercentages
     * @param  array<int, array<string, mixed>>|null  $groups  precomputed groups, used instead of grouping by $groupKey
     * @return array{capture_type: string, tasks_count: int, records_count: int, planned_pounds: ?float, net_weight?: ?float, produced_lbs?: ?float, progress_pct: ?float, totals: array<string, ?float>, groups: array<int, array<string, mixed>>, by_task: array<int, array<string, mixed>>}
     */
    private function summarize(
        CaptureType $captureType,
        Collection $records,
        Collection $tasks,
        array $totalColumns,
        string $producedColumn,
        string $producedKey,
        array $percentages,
        string $groupKey,
        array $groupColumns,
        array $groupPercentages,
        ?array $groups = null,
    ): array {
        $plannedPounds = $tasks->isEmpty() ? null : (float) $tasks->sum(fn (WeeklyPlanTask $task) => $this->plannedPounds($task));
        $producedLbs = $this->sumColumn($records, $producedColumn);

        $totals = [];

        foreach ($totalColumns as $column) {
            $totals[$column] = $this->sumColumn($records, $column);
        }

        foreach ($percentages as $name => [$numerator, $denominator]) {
            $totals[$name] = $this->weightedPercentage($records, $numerator, $denominator);
        }

        return [
            'capture_type' => $captureType->value,
            'tasks_count' => $tasks->count(),
            'records_count' => $records->count(),
            'planned_pounds' => $plannedPounds,
            $producedKey => $producedLbs,
            'progress_pct' => $this->progressPercentage($producedLbs, $plannedPounds),
            'totals' => $totals,
            'groups' => $groups ?? $this->groups($records, $groupKey, $groupColumns, $groupPercentages),
            'by_task' => $this->byTask($records, $tasks, $producedColumn, $producedKey, $percentages),
        ];
    }

    /**
     * Group the records by the given key and summarize each group.
     *
     * @param  Collection<int, Model>  $records
     * @param  array<int, string>  $columns
     * @param  array<string, array{0: string, 1: string}>  $percentages
     * @return array<int, array<string, mixed>>
     */
    private function groups(Collection $records, string $groupKey, array $columns, array $percentages): array
    {
        return $records
            ->groupBy(fn (Model $record) => $record->{$groupKey} ?? self::EMPTY_GROUP_LABEL)
            ->map(function (Collection $groupRecords, string|int $key) use ($groupKey, $columns, $percentages) {
                $group = [
                    $groupKey => $key,
                    'records_count' => $groupRecords->count(),
                ];

                foreach ($columns as $column) {
                    $group[$column] = $this->sumColumn($groupRecords, $column);
                }

                foreach ($percentages as $name => [$numerator, $denominator]) {
                    $group[$name] = $this->weightedPercentage($groupRecords, $numerator, $denominator);
                }

                return $group;
            })
            ->values()
            ->all();
    }

    /**
     * Summarize the records of each task in scope.
     *
     * @param  Collection<int, Model>  $records
     * @param  Collection<int, WeeklyPlanTask>  $tasks
     * @param  array<string, array{0: string, 1: string}>  $percentages
     * @return array<int, array<string, mixed>>
     */
    private function byTask(Collection $records, Collection $tasks, string $producedColumn, string $producedKey, array $percentages): array
    {
        $recordsByTask = $records->groupBy('weekly_plan_task_id');

        return $tasks
            ->map(function (WeeklyPlanTask $task) use ($recordsByTask, $producedColumn, $producedKey, $percentages) {
                $taskRecords = $recordsByTask->get($task->id, collect());
                $producedLbs = $this->sumColumn($taskRecords, $producedColumn);

                $row = [
                    'task_id' => $task->id,
                    'line_code' => $task->performance?->line?->code,
                    'sku_code' => $task->performance?->sku?->code,
                    'operation_date' => $task->operation_date?->format('Y-m-d'),
                    'status' => $task->status,
                    'records_count' => $taskRecords->count(),
                    $producedKey => $producedLbs,
                    'progress_pct' => $this->progressPercentage($producedLbs, $this->plannedPounds($task)),
                ];

                foreach ($percentages as $name => [$numerator, $denominator]) {
                    $row[$name] = $this->weightedPercentage($taskRecords, $numerator, $denominator);
                }

                return $row;
            })
            ->values()
            ->all();
    }

    /**
     * Sum a column ignoring nulls; null when every value is null.
     *
     * @param  Collection<int, Model>  $records
     */
    private function sumColumn(Collection $records, string $column): ?float
    {
        $values = $records->pluck($column)->reject(fn (mixed $value) => $value === null);

        if ($values->isEmpty()) {
            return null;
        }

        return (float) $values->sum(fn (mixed $value) => (float) $value);
    }

    /**
     * Weighted percentage Σ numerator / Σ denominator × 100 over the rows where both values are present.
     *
     * @param  Collection<int, Model>  $records
     */
    private function weightedPercentage(Collection $records, string $numerator, string $denominator): ?float
    {
        $rows = $records->filter(fn (Model $record) => $record->{$numerator} !== null && $record->{$denominator} !== null);

        $denominatorSum = (float) $rows->sum(fn (Model $record) => (float) $record->{$denominator});

        if ($denominatorSum == 0.0) {
            return null;
        }

        $numeratorSum = (float) $rows->sum(fn (Model $record) => (float) $record->{$numerator});

        return $numeratorSum / $denominatorSum * 100;
    }

    /**
     * Planned pounds of a task: boxes × SKU presentation.
     */
    private function plannedPounds(WeeklyPlanTask $task): float
    {
        return (float) $task->boxes * (float) ($task->performance?->sku?->presentation ?? 0);
    }

    /**
     * Progress percentage of produced over planned pounds; null when nothing was planned.
     */
    private function progressPercentage(?float $producedLbs, ?float $plannedPounds): ?float
    {
        if (! $plannedPounds) {
            return null;
        }

        return (float) ($producedLbs ?? 0) / $plannedPounds * 100;
    }
}
