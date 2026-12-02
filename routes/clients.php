<?php

use App\Http\Controllers\ClientsController;
use Illuminate\Support\Facades\Route;

Route::middleware('jwt.auth')->group(function () {
    Route::post('/clients/uploadFile', [ClientsController::class, 'uploadFile'])->middleware('permission:clients.manage');

    Route::apiResource('/clients', ClientsController::class)->only(['index', 'show'])->middleware('permission:clients.view');
    Route::apiResource('/clients', ClientsController::class)->except(['index', 'show'])->middleware('permission:clients.manage');
});
