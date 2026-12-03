<?php

use App\Http\Controllers\TimeoutsController;
use Illuminate\Support\Facades\Route;

Route::middleware('jwt.auth')->group(function () {
    Route::post('/timeouts/uploadFile', [TimeoutsController::class, 'uploadFile'])->middleware('permission:timeouts.manage');

    Route::apiResource('/timeouts', TimeoutsController::class)->only(['index', 'show'])->middleware('permission:timeouts.view');
    Route::apiResource('/timeouts', TimeoutsController::class)->except(['index', 'show'])->middleware('permission:timeouts.manage');
});
