<?php

use App\Http\Controllers\LineActivitiesController;
use App\Http\Controllers\LineDependenciesController;
use App\Http\Controllers\LineFieldsController;
use App\Http\Controllers\LinesController;
use App\Http\Controllers\PositionsController;
use Illuminate\Support\Facades\Route;

Route::middleware('jwt.auth')->group(function () {
    Route::post('/lines/uploadFile', [LinesController::class, 'uploadFile'])->middleware('permission:lines.manage');
    Route::post('/lines/copyConfiguration', [LinesController::class, 'copyConfiguration'])->middleware('permission:lines.manage');
    Route::post('/positions/uploadFile', [PositionsController::class, 'uploadFile'])->middleware('permission:positions.manage');

    Route::apiResource('/lines', LinesController::class)->only(['index', 'show'])->middleware('permission:lines.view');
    Route::apiResource('/lines', LinesController::class)->except(['index', 'show'])->middleware('permission:lines.manage');

    Route::apiResource('/positions', PositionsController::class)->only(['index', 'show'])->middleware('permission:positions.view');
    Route::apiResource('/positions', PositionsController::class)->except(['index', 'show'])->middleware('permission:positions.manage');

    Route::apiResource('/line-dependencies', LineDependenciesController::class)->only(['index', 'show'])->middleware('permission:line-dependencies.view');
    Route::apiResource('/line-dependencies', LineDependenciesController::class)->except(['index', 'show'])->middleware('permission:line-dependencies.manage');
});

// FUNCTIONALITYS
Route::middleware('jwt.auth')->group(function () {
    Route::get('/lines/{code}/fields', [LineFieldsController::class, 'fields'])->middleware('permission:lines.view');
    Route::post('/lines/{code}/fields', [LineFieldsController::class, 'assignField'])->middleware('permission:lines.manage');
    Route::patch('/line-fields/{id}', [LineFieldsController::class, 'updateField'])->middleware('permission:lines.manage');
    Route::delete('/line-fields/{id}', [LineFieldsController::class, 'removeField'])->middleware('permission:lines.manage');

    Route::get('/lines/{code}/activities', [LineActivitiesController::class, 'activities'])->middleware('permission:lines.view');
    Route::post('/lines/{code}/activities', [LineActivitiesController::class, 'assignActivity'])->middleware('permission:lines.manage');
    Route::delete('/line-activities/{id}', [LineActivitiesController::class, 'removeActivity'])->middleware('permission:lines.manage');
});
