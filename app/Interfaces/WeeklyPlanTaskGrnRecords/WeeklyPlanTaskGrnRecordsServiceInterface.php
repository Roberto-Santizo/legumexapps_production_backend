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
     * Recalculate the percentages of every product of the GRN and the GRN aggregates.
     */
    public function recalculateGrnRecord(WeeklyPlanTaskGrnRecord $grnRecord): void;
}
