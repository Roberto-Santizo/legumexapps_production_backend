<?php

use App\Http\Controllers\DashboardsController;
use Illuminate\Support\Facades\Route;

// FUNCTIONALITYS
Route::middleware(['jwt.auth', 'permission:dashboards.view'])->group(function () {
    Route::get('/dashboards/inProgressTasks', [DashboardsController::class, 'getInProgressTasks']);
    Route::get('/dashboards/weeklyFinishedTasks', [DashboardsController::class, 'getWeeklyFinishedTasks']);
    Route::get('/dashboards/weeklyLineCompliance', [DashboardsController::class, 'getWeeklyLineCompliance']);
});
