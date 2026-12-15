<?php

namespace App\Interfaces\WeeklyPlanTaskGrnRecords;

use App\Models\WeeklyPlanTaskGrnRecord;
use Illuminate\Http\Request;

interface WeeklyPlanTaskGrnRecordsServiceInterface
{
    public function getWeeklyPlanTaskGrnRecords(Request $request);

    public function createWeeklyPlanTaskGrnRecord(array $data);

    public function getWeeklyPlanTaskGrnRecordById(string $id);

    public function updateWeeklyPlanTaskGrnRecordById(array $data, string $id);

    public function deleteWeeklyPlanTaskGrnRecordById(string $id);

    /**
     * Close the GRN capturing its applied raw material and rejected pounds; after closing, the GRN and its products
     * can only be modified with the weekly-plan-task-grn-records.update permission.
     */
    public function closeWeeklyPlanTaskGrnRecordById(array $data, string $id);

    /**
     * An open GRN (and its products) can be modified with weekly-plan-tasks.execute while its task is in progress; a
     * closed one only with the
     * weekly-plan-task-grn-records.update permission, whatever the task status.
     */
    public function ensureCanModify(WeeklyPlanTaskGrnRecord $grnRecord): void;

    /**
     * Recalculate the percentages of every product of the GRN and the GRN aggregates.
     */
    public function recalculateGrnRecord(WeeklyPlanTaskGrnRecord $grnRecord): void;

    /**
     * TOTAL row of the GRN table and production by raw material of a product task.
     *
     * @return array{totals: array<string, ?float>, byRawMaterial: array<int, array<string, mixed>>}
     */
    public function getWeeklyPlanTaskProductSummary(string $id): array;
}
