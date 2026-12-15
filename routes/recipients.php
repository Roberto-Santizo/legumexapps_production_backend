<?php

use App\Http\Controllers\RecipientsController;
use Illuminate\Support\Facades\Route;

Route::middleware('jwt.auth')->group(function () {
    Route::apiResource('/recipients', RecipientsController::class)->only(['index', 'show'])->middleware('permission:recipients.view');
    Route::apiResource('/recipients', RecipientsController::class)->except(['index', 'show'])->middleware('permission:recipients.manage');
});
