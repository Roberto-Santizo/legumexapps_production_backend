<?php

namespace App\Http\Controllers;

use App\Helpers\ResponseHandler;
use App\Http\Requests\Dashboards\DashboardRangeRequest;
use App\Http\Resources\Dashboards\DashboardClientsResource;
use App\Http\Resources\Dashboards\DashboardDailyTrendResource;
use App\Http\Resources\Dashboards\DashboardLinesResource;
use App\Http\Resources\Dashboards\DashboardSummaryResource;
use App\Http\Resources\Dashboards\DashboardTimeoutsResource;
use App\Interfaces\Dashboards\DashboardsServiceInterface;

class DashboardsController extends Controller
{
    /**
     * General KPIs and task count per status.
     */
    public function getSummary(DashboardRangeRequest $request, DashboardsServiceInterface $service)
    {
        try {
            [$startDate, $endDate] = $service->resolveDateRange($request->validated('startDate'), $request->validated('endDate'));
            $data = $service->getTasksInRange($startDate, $endDate);

            return ResponseHandler::success(new DashboardSummaryResource($data), 'Resumen Obtenido Correctamente', 200);
        } catch (\Throwable $th) {
            return ResponseHandler::error($th);
        }
    }

    /**
     * KPIs per production line.
     */
    public function getLines(DashboardRangeRequest $request, DashboardsServiceInterface $service)
    {
        try {
            [$startDate, $endDate] = $service->resolveDateRange($request->validated('startDate'), $request->validated('endDate'));
            $data = $service->getTasksInRange($startDate, $endDate);

            return ResponseHandler::success(new DashboardLinesResource($data), 'Indicadores por Línea Obtenidos Correctamente', 200);
        } catch (\Throwable $th) {
            return ResponseHandler::error($th);
        }
    }

    /**
     * Downtime by reason and line, and the timeouts open right now.
     */
    public function getTimeouts(DashboardRangeRequest $request, DashboardsServiceInterface $service)
    {
        try {
            [$startDate, $endDate] = $service->resolveDateRange($request->validated('startDate'), $request->validated('endDate'));
            $data = $service->getTimeoutsInRange($startDate, $endDate);

            return ResponseHandler::success(new DashboardTimeoutsResource($data), 'Tiempos Muertos Obtenidos Correctamente', 200);
        } catch (\Throwable $th) {
            return ResponseHandler::error($th);
        }
    }

    /**
     * Production per day of the range.
     */
    public function getDailyTrend(DashboardRangeRequest $request, DashboardsServiceInterface $service)
    {
        try {
            [$startDate, $endDate] = $service->resolveDateRange($request->validated('startDate'), $request->validated('endDate'));
            $tasks = $service->getTasksInRange($startDate, $endDate);

            return ResponseHandler::success(
                new DashboardDailyTrendResource(['tasks' => $tasks, 'startDate' => $startDate, 'endDate' => $endDate]),
                'Tendencia Diaria Obtenida Correctamente',
                200
            );
        } catch (\Throwable $th) {
            return ResponseHandler::error($th);
        }
    }

    /**
     * Production per client and SKU.
     */
    public function getClients(DashboardRangeRequest $request, DashboardsServiceInterface $service)
    {
        try {
            [$startDate, $endDate] = $service->resolveDateRange($request->validated('startDate'), $request->validated('endDate'));
            $data = $service->getTasksInRange($startDate, $endDate);

            return ResponseHandler::success(new DashboardClientsResource($data), 'Producción por Cliente Obtenida Correctamente', 200);
        } catch (\Throwable $th) {
            return ResponseHandler::error($th);
        }
    }
}
