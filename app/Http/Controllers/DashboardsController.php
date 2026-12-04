<?php

namespace App\Http\Controllers;

use App\Helpers\ResponseHandler;
use App\Http\Requests\Dashboards\DashboardWeeklyPlanRequest;
use App\Http\Resources\Dashboards\DashboardInProgressTasksResource;
use App\Http\Resources\Dashboards\DashboardWeeklyFinishedTasksResource;
use App\Http\Resources\Dashboards\DashboardWeeklyLineComplianceResource;
use App\Interfaces\Dashboards\DashboardsServiceInterface;

class DashboardsController extends Controller
{
    /**
     * Summary of every task in progress.
     */
    public function getInProgressTasks(DashboardsServiceInterface $service)
    {
        try {
            $tasks = $service->getInProgressTasks();

            return ResponseHandler::success(new DashboardInProgressTasksResource($tasks), 'Tareas en Progreso Obtenidas Correctamente', 200);
        } catch (\Throwable $th) {
            return ResponseHandler::error($th);
        }
    }

    /**
     * Summary of the finished tasks of a weekly plan (current week by default).
     */
    public function getWeeklyFinishedTasks(DashboardWeeklyPlanRequest $request, DashboardsServiceInterface $service)
    {
        try {
            $weeklyPlan = $service->resolveWeeklyPlan($request->validated('weeklyPlanId'));
            $tasks = $service->getFinishedTasksByWeeklyPlan($weeklyPlan);

            return ResponseHandler::success(
                new DashboardWeeklyFinishedTasksResource(['weeklyPlan' => $weeklyPlan, 'tasks' => $tasks]),
                'Tareas Finalizadas de la Semana Obtenidas Correctamente',
                200
            );
        } catch (\Throwable $th) {
            return ResponseHandler::error($th);
        }
    }

    /**
     * Scheduled vs finished tasks per line of a weekly plan (current week by default).
     */
    public function getWeeklyLineCompliance(DashboardWeeklyPlanRequest $request, DashboardsServiceInterface $service)
    {
        try {
            $weeklyPlan = $service->resolveWeeklyPlan($request->validated('weeklyPlanId'));
            $tasks = $service->getScheduledTasksByWeeklyPlan($weeklyPlan);

            return ResponseHandler::success(
                new DashboardWeeklyLineComplianceResource(['weeklyPlan' => $weeklyPlan, 'tasks' => $tasks]),
                'Cumplimiento por Línea Obtenido Correctamente',
                200
            );
        } catch (\Throwable $th) {
            return ResponseHandler::error($th);
        }
    }
}
