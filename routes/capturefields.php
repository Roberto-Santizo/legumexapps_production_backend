<?php

use App\Http\Controllers\CaptureFieldsController;
use Illuminate\Support\Facades\Route;

Route::middleware('jwt.auth')->group(function () {
    Route::apiResource('/capture-fields', CaptureFieldsController::class)->parameters(['capture-fields' => 'id'])
        ->only(['index', 'show'])->middleware('permission:capture-fields.view');
    Route::apiResource('/capture-fields', CaptureFieldsController::class)->parameters(['capture-fields' => 'id'])
        ->except(['index', 'show'])->middleware('permission:capture-fields.manage');
});
