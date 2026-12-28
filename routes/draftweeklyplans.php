<?php

use App\Http\Controllers\DraftWeeklyPlansController;
use Illuminate\Support\Facades\Route;

Route::middleware('jwt.auth')->group(function () {
    Route::apiResource('/draft-weekly-plans', DraftWeeklyPlansController::class)->only(['index', 'show'])->middleware('permission:draft-weekly-plans.view');
    Route::apiResource('/draft-weekly-plans', DraftWeeklyPlansController::class)->except(['index', 'show'])->middleware('permission:draft-weekly-plans.manage');
});

// FUNCTIONALITYS
Route::middleware('jwt.auth')->group(function () {
    Route::post('/draft-weekly-plans/{id}/confirm', [DraftWeeklyPlansController::class, 'confirm'])->middleware('permission:draft-weekly-plans.confirm');
    Route::get('/draft-weekly-plans/{id}/hoursPerLine', [DraftWeeklyPlansController::class, 'hoursPerLine'])->middleware('permission:draft-weekly-plans.view');
    Route::get('/draft-weekly-plans/{id}/packingMaterialNecessity', [DraftWeeklyPlansController::class, 'getPackingMaterialNecessity'])->middleware('permission:draft-weekly-plans.view');
    Route::get('/draft-weekly-plans/{id}/rawMaterialNecessity', [DraftWeeklyPlansController::class, 'getRawMaterialNecessity'])->middleware('permission:draft-weekly-plans.view');
    Route::get('/draft-weekly-plans/{id}/exportTasks', [DraftWeeklyPlansController::class, 'exportTasks'])->middleware('permission:draft-weekly-plans.view');
});
