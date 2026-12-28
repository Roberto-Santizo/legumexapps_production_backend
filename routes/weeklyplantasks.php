<?php

use App\Http\Controllers\PackingMaterialTransactionsController;
use App\Http\Controllers\WeeklyPlanTaskAssistantController;
use App\Http\Controllers\WeeklyPlanTaskEmployeesController;
use App\Http\Controllers\WeeklyPlanTaskGrnRecordsController;
use App\Http\Controllers\WeeklyPlanTaskLotRecordsController;
use App\Http\Controllers\WeeklyPlanTaskObservationsController;
use App\Http\Controllers\WeeklyPlanTaskPerformanceRecordsController;
use App\Http\Controllers\WeeklyPlanTaskProductRecordsController;
use App\Http\Controllers\WeeklyPlanTasksController;
use App\Http\Controllers\WeeklyPlanTaskTimeoutsController;
use Illuminate\Support\Facades\Route;

Route::middleware('jwt.auth')->group(function () {
    Route::apiResource('/weekly-plan-tasks', WeeklyPlanTasksController::class)->only(['index', 'show'])->middleware('permission:weekly-plan-tasks.view');
    Route::apiResource('/weekly-plan-tasks', WeeklyPlanTasksController::class)->except(['index', 'show'])->middleware('permission:weekly-plan-tasks.manage');

    Route::apiResource('/weekly-plan-task-observations', WeeklyPlanTaskObservationsController::class)->only(['index', 'show'])->middleware('permission:weekly-plan-tasks.view');
    Route::apiResource('/weekly-plan-task-observations', WeeklyPlanTaskObservationsController::class)->except(['index', 'show'])->middleware('permission:weekly-plan-tasks.execute');

    Route::apiResource('/weekly-plan-task-performance-records', WeeklyPlanTaskPerformanceRecordsController::class)
        ->parameters(['weekly-plan-task-performance-records' => 'id'])
        ->only(['index', 'show'])->middleware('permission:weekly-plan-tasks.view');
    Route::apiResource('/weekly-plan-task-performance-records', WeeklyPlanTaskPerformanceRecordsController::class)
        ->parameters(['weekly-plan-task-performance-records' => 'id'])
        ->except(['index', 'show'])->middleware('permission:weekly-plan-tasks.execute');

    Route::apiResource('/weekly-plan-task-lot-records', WeeklyPlanTaskLotRecordsController::class)
        ->parameters(['weekly-plan-task-lot-records' => 'id'])
        ->only(['index', 'show'])->middleware('permission:weekly-plan-tasks.view');
    Route::apiResource('/weekly-plan-task-lot-records', WeeklyPlanTaskLotRecordsController::class)
        ->parameters(['weekly-plan-task-lot-records' => 'id'])
        ->except(['index', 'show'])->middleware('permission:weekly-plan-tasks.execute');

    Route::apiResource('/weekly-plan-task-grn-records', WeeklyPlanTaskGrnRecordsController::class)
        ->parameters(['weekly-plan-task-grn-records' => 'id'])
        ->only(['index', 'show'])->middleware('permission:weekly-plan-tasks.view');
    Route::apiResource('/weekly-plan-task-grn-records', WeeklyPlanTaskGrnRecordsController::class)
        ->parameters(['weekly-plan-task-grn-records' => 'id'])
        ->only(['store'])->middleware('permission:weekly-plan-tasks.execute');
    // A closed GRN (and its products) is only modified with weekly-plan-task-grn-records.update, checked in the service.
    Route::apiResource('/weekly-plan-task-grn-records', WeeklyPlanTaskGrnRecordsController::class)
        ->parameters(['weekly-plan-task-grn-records' => 'id'])
        ->only(['update', 'destroy'])->middleware('permission:weekly-plan-tasks.execute,weekly-plan-task-grn-records.update');

    Route::apiResource('/weekly-plan-task-product-records', WeeklyPlanTaskProductRecordsController::class)
        ->parameters(['weekly-plan-task-product-records' => 'id'])
        ->only(['index', 'show'])->middleware('permission:weekly-plan-tasks.view');
    Route::apiResource('/weekly-plan-task-product-records', WeeklyPlanTaskProductRecordsController::class)
        ->parameters(['weekly-plan-task-product-records' => 'id'])
        ->only(['store', 'update', 'destroy'])->middleware('permission:weekly-plan-tasks.execute,weekly-plan-task-grn-records.update');
});

// FUNCTIONALITYS
Route::middleware('jwt.auth')->group(function () {
    Route::post('/weekly-plan-tasks/assignOperationDate', [WeeklyPlanTasksController::class, 'assignOperationDate'])->middleware('permission:weekly-plan-tasks.manage');
    Route::post('/weekly-plan-tasks/splitTask', [WeeklyPlanTasksController::class, 'splitTask'])->middleware('permission:weekly-plan-tasks.manage');
    Route::get('/weekly-plan-tasks/{id}/packingMaterialItems', [WeeklyPlanTasksController::class, 'packingMaterialItems'])->middleware('permission:weekly-plan-tasks.view');
    Route::get('/weekly-plan-tasks/{id}/packingMaterialReturnItems', [WeeklyPlanTasksController::class, 'packingMaterialReturnItems'])->middleware('permission:weekly-plan-tasks.view');
    Route::post('/weekly-plan-tasks/{id}/packingMaterialReturn', [PackingMaterialTransactionsController::class, 'createReturn'])->middleware('permission:packing-material-transactions.manage');
    Route::post('/weekly-plan-task-grn-records/{id}/close', [WeeklyPlanTaskGrnRecordsController::class, 'close'])->middleware('permission:weekly-plan-tasks.execute');
    Route::get('/weekly-plan-tasks/{id}/productSummary', [WeeklyPlanTaskGrnRecordsController::class, 'productSummary'])->middleware('permission:weekly-plan-tasks.view');
    Route::get('/weekly-plan-tasks/{id}/exportTemplate', [WeeklyPlanTasksController::class, 'exportTemplate'])->middleware('permission:weekly-plan-tasks.production-control');
    Route::patch('/weekly-plan-tasks/{id}/status', [WeeklyPlanTasksController::class, 'updateStatus'])->middleware('permission:weekly-plan-tasks.update-status');
    Route::post('/weekly-plan-tasks/{id}/start', [WeeklyPlanTasksController::class, 'start'])->middleware('permission:weekly-plan-tasks.execute');
    Route::post('/weekly-plan-tasks/{id}/end', [WeeklyPlanTasksController::class, 'end'])->middleware('permission:weekly-plan-tasks.execute');

    Route::get('/weekly-plan-tasks/{id}/availableEmployees', [WeeklyPlanTaskEmployeesController::class, 'availableEmployees'])->middleware('permission:weekly-plan-tasks.view');
    Route::get('/weekly-plan-tasks/{id}/employees', [WeeklyPlanTaskEmployeesController::class, 'employees'])->middleware('permission:weekly-plan-tasks.view');
    Route::post('/weekly-plan-tasks/{id}/confirmEmployees', [WeeklyPlanTaskEmployeesController::class, 'confirmEmployees'])->middleware('permission:weekly-plan-tasks.execute');
    Route::get('/weekly-plan-tasks/lines/{code}/lastEmployeesConfiguration', [WeeklyPlanTaskEmployeesController::class, 'lastEmployeesConfiguration'])->middleware('permission:weekly-plan-tasks.view');
    Route::post('/weekly-plan-tasks/{id}/confirmEmployeesByPosition', [WeeklyPlanTaskEmployeesController::class, 'confirmEmployeesByPosition'])->middleware('permission:weekly-plan-tasks.execute');
    Route::patch('/weekly-plan-task-employees/{id}', [WeeklyPlanTaskEmployeesController::class, 'updateEmployeeActivity'])->middleware('permission:weekly-plan-tasks.execute');
    Route::delete('/weekly-plan-task-employees/{id}', [WeeklyPlanTaskEmployeesController::class, 'removeEmployee'])->middleware('permission:weekly-plan-tasks.execute');

    Route::get('/weekly-plan-tasks/{id}/timeouts', [WeeklyPlanTaskTimeoutsController::class, 'timeouts'])->middleware('permission:weekly-plan-tasks.view');
    Route::post('/weekly-plan-tasks/{id}/startTimeout', [WeeklyPlanTaskTimeoutsController::class, 'startTimeout'])->middleware('permission:weekly-plan-tasks.execute');
    Route::post('/weekly-plan-task-timeouts/{id}/end', [WeeklyPlanTaskTimeoutsController::class, 'endTimeout'])->middleware('permission:weekly-plan-tasks.execute');
    Route::patch('/weekly-plan-task-timeouts/{id}', [WeeklyPlanTaskTimeoutsController::class, 'updateTimeout'])->middleware('permission:weekly-plan-tasks.execute');
    Route::delete('/weekly-plan-task-timeouts/{id}', [WeeklyPlanTaskTimeoutsController::class, 'deleteTimeout'])->middleware('permission:weekly-plan-tasks.execute');

    Route::middleware('permission:weekly-plan-task-assistant.use')->group(function () {
        Route::post('/weekly-plan-task-assistant/ask', [WeeklyPlanTaskAssistantController::class, 'ask'])
            ->middleware('throttle:weekly-plan-task-assistant');
        Route::get('/weekly-plan-task-assistant/conversations', [WeeklyPlanTaskAssistantController::class, 'conversations']);
        Route::get('/weekly-plan-task-assistant/conversations/{id}/messages', [WeeklyPlanTaskAssistantController::class, 'messages']);
        Route::delete('/weekly-plan-task-assistant/conversations/{id}', [WeeklyPlanTaskAssistantController::class, 'deleteConversation']);
    });
});
