<?php

use App\Http\Controllers\PackingMaterialsController;
use App\Http\Controllers\PackingMaterialTransactionItemsController;
use App\Http\Controllers\PackingMaterialTransactionsController;
use App\Http\Controllers\RawMaterialsController;
use Illuminate\Support\Facades\Route;

Route::middleware('jwt.auth')->group(function () {
    Route::post('/packing-materials/uploadFile', [PackingMaterialsController::class, 'uploadFile'])->middleware('permission:packing-materials.manage');
    Route::post('/raw-materials/uploadFile', [RawMaterialsController::class, 'uploadFile'])->middleware('permission:raw-materials.manage');

    Route::apiResource('/packing-materials', PackingMaterialsController::class)->only(['index', 'show'])->middleware('permission:packing-materials.view');
    Route::apiResource('/packing-materials', PackingMaterialsController::class)->except(['index', 'show'])->middleware('permission:packing-materials.manage');

    Route::apiResource('/raw-materials', RawMaterialsController::class)->only(['index', 'show'])->middleware('permission:raw-materials.view');
    Route::apiResource('/raw-materials', RawMaterialsController::class)->except(['index', 'show'])->middleware('permission:raw-materials.manage');

    Route::apiResource('/packing-material-transactions', PackingMaterialTransactionsController::class)->only(['index', 'show'])->middleware('permission:packing-material-transactions.view');
    Route::apiResource('/packing-material-transactions', PackingMaterialTransactionsController::class)->except(['index', 'show'])->middleware('permission:packing-material-transactions.manage');

    Route::apiResource('/pm-transaction-items', PackingMaterialTransactionItemsController::class)->only(['index', 'show'])->middleware('permission:packing-material-transactions.view');
    Route::apiResource('/pm-transaction-items', PackingMaterialTransactionItemsController::class)->except(['index', 'show'])->middleware('permission:packing-material-transactions.manage');
});
