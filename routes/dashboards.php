<?php

use App\Http\Controllers\DashboardsController;
use Illuminate\Support\Facades\Route;

// FUNCTIONALITYS
Route::middleware(['jwt.auth', 'permission:dashboards.view'])->group(function () {
    Route::get('/dashboards/summary', [DashboardsController::class, 'getSummary']);
    Route::get('/dashboards/lines', [DashboardsController::class, 'getLines']);
    Route::get('/dashboards/timeouts', [DashboardsController::class, 'getTimeouts']);
    Route::get('/dashboards/dailyTrend', [DashboardsController::class, 'getDailyTrend']);
    Route::get('/dashboards/clients', [DashboardsController::class, 'getClients']);
});
