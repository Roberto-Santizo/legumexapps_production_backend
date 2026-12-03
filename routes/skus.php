<?php

use App\Http\Controllers\LineSkuActivitiesController;
use App\Http\Controllers\LineSkusController;
use App\Http\Controllers\SkuPackingMaterialsController;
use App\Http\Controllers\SkuRawMaterialsController;
use App\Http\Controllers\SkusController;
use Illuminate\Support\Facades\Route;

Route::middleware('jwt.auth')->group(function () {
    Route::post('/skus/uploadFile', [SkusController::class, 'uploadFile'])->middleware('permission:skus.manage');
    Route::post('/performances/uploadFile', [LineSkusController::class, 'uploadFile'])->middleware('permission:performances.manage');
    Route::patch('/performances/{id}/toggle-status', [LineSkusController::class, 'toggleStatus'])->middleware('permission:performances.manage');

    Route::get('/performances/{id}/activities', [LineSkuActivitiesController::class, 'activities'])->middleware('permission:performances.view');
    Route::post('/performances/{id}/activities', [LineSkuActivitiesController::class, 'assignActivity'])->middleware('permission:performances.manage');
    Route::patch('/line-sku-activities/{id}', [LineSkuActivitiesController::class, 'updateActivity'])->middleware('permission:performances.manage');
    Route::delete('/line-sku-activities/{id}', [LineSkuActivitiesController::class, 'removeActivity'])->middleware('permission:performances.manage');

    Route::apiResource('/skus', SkusController::class)->only(['index', 'show'])->middleware('permission:skus.view');
    Route::apiResource('/skus', SkusController::class)->except(['index', 'show'])->middleware('permission:skus.manage');

    Route::apiResource('/performances', LineSkusController::class)->only(['index', 'show'])->middleware('permission:performances.view');
    Route::apiResource('/performances', LineSkusController::class)->except(['index', 'show'])->middleware('permission:performances.manage');

    Route::apiResource('/sku-packing-materials', SkuPackingMaterialsController::class)->only(['index', 'show'])->middleware('permission:skus.view');
    Route::apiResource('/sku-packing-materials', SkuPackingMaterialsController::class)->except(['index', 'show'])->middleware('permission:sku-packing-materials.manage');

    Route::apiResource('/sku-raw-materials', SkuRawMaterialsController::class)->only(['index', 'show'])->middleware('permission:skus.view');
    Route::apiResource('/sku-raw-materials', SkuRawMaterialsController::class)->except(['index', 'show'])->middleware('permission:sku-raw-materials.manage');
});
