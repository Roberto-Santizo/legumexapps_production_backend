<?php

use App\Http\Controllers\WeeklyPlansController;
use Illuminate\Support\Facades\Route;

Route::middleware('jwt.auth')->group(function () {
    Route::apiResource('/weekly-plans', WeeklyPlansController::class)->only(['index', 'show'])->middleware('permission:weekly-plans.view');
    Route::apiResource('/weekly-plans', WeeklyPlansController::class)->only(['store', 'destroy'])->middleware('permission:weekly-plans.manage');
    Route::apiResource('/weekly-plans', WeeklyPlansController::class)->only(['update'])->middleware('permission:weekly-plans.update');
});

// FUNCTIONALITYS
Route::middleware('jwt.auth')->group(function () {
    Route::get('/weekly-plans/tasksForCalendar/{id}', [WeeklyPlansController::class, 'getTasksForCalendar'])->middleware('permission:weekly-plans.view');
    Route::get('/weekly-plans/summaryToday/{id}', [WeeklyPlansController::class, 'getWeeklyPlanSummaryToday'])->middleware('permission:weekly-plans.view');
    Route::get('/weekly-plans/{id}/exportTasks', [WeeklyPlansController::class, 'exportTasks'])->middleware('permission:weekly-plans.view');
    Route::get('/weekly-plans/{id}/exportPackingMaterialItems', [WeeklyPlansController::class, 'exportPackingMaterialItems'])->middleware('permission:weekly-plans.view');
});
