<?php

namespace App\Http\Controllers;

use App\Exports\WeeklyPlanTaskProductionControlExport;
use App\Helpers\ResponseHandler;
use App\Http\Requests\WeeklyPlanTasks\AssignOperationDateRequest;
use App\Http\Requests\WeeklyPlanTasks\CreateWeeklyPlanTaskRequest;
use App\Http\Requests\WeeklyPlanTasks\EndWeeklyPlanTaskRequest;
use App\Http\Requests\WeeklyPlanTasks\SplitWeeklyPlanTaskRequest;
use App\Http\Requests\WeeklyPlanTasks\UpdateWeeklyPlanTaskRequest;
use App\Http\Requests\WeeklyPlanTasks\UpdateWeeklyPlanTaskStatusRequest;
use App\Http\Resources\WeeklyPlanTasks\PaginatedWeeklyPlanTasksResource;
use App\Http\Resources\WeeklyPlanTasks\WeeklyPlanTaskPackingMaterialItemResource;
use App\Http\Resources\WeeklyPlanTasks\WeeklyPlanTaskPackingMaterialReturnItemResource;
use App\Http\Resources\WeeklyPlanTasks\WeeklyPlanTaskResource;
use App\Interfaces\WeeklyPlanTasks\WeeklyPlanTasksServiceInterface;
use Illuminate\Http\Request;
use Maatwebsite\Excel\Facades\Excel;

class WeeklyPlanTasksController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(Request $request, WeeklyPlanTasksServiceInterface $service)
    {
        try {
            $limit = $request->query('limit');
            $weeklyPlanTasks = $service->getWeeklyPlanTasks($limit, $request);

            $response = $limit ? new PaginatedWeeklyPlanTasksResource($weeklyPlanTasks) : WeeklyPlanTaskResource::collection($weeklyPlanTasks);

            return ResponseHandler::success($response, 'Tareas del Plan Semanal Obtenidas Correctamente', 200);
        } catch (\Throwable $th) {
            return ResponseHandler::error($th);
        }
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(CreateWeeklyPlanTaskRequest $request, WeeklyPlanTasksServiceInterface $service)
    {
        try {
            $data = $request->validated();
            $result = $service->createWeeklyPlanTask($data, $request->user());

            return ResponseHandler::success($result, 'Tarea del Plan Semanal Creada Correctamente', 201);
        } catch (\Throwable $th) {
            return ResponseHandler::error($th);
        }
    }

    /**
     * Display the specified resource.
     */
    public function show(string $id, WeeklyPlanTasksServiceInterface $service)
    {
        try {
            $weeklyPlanTask = $service->getWeeklyPlanTaskById($id);

            return ResponseHandler::success(new WeeklyPlanTaskResource($weeklyPlanTask), 'Tarea del Plan Semanal Obtenida Correctamente', 200);
        } catch (\Throwable $th) {
            return ResponseHandler::error($th);
        }
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(UpdateWeeklyPlanTaskRequest $request, string $id, WeeklyPlanTasksServiceInterface $service)
    {
        try {
            $data = $request->validated();
            $result = $service->updateWeeklyPlanTaskById($data, $id);

            return ResponseHandler::success($result, 'Tarea del Plan Semanal Actualizada Correctamente', 200);
        } catch (\Throwable $th) {
            return ResponseHandler::error($th);
        }
    }

    /**
     * Update only the status of the given weekly plan task.
     */
    public function updateStatus(UpdateWeeklyPlanTaskStatusRequest $request, string $id, WeeklyPlanTasksServiceInterface $service)
    {
        try {
            $data = $request->validated();
            $task = $service->updateWeeklyPlanTaskStatus($id, $data['status']);

            return ResponseHandler::success(new WeeklyPlanTaskResource($task), 'Estado de la Tarea Actualizado Correctamente', 200);
        } catch (\Throwable $th) {
            return ResponseHandler::error($th);
        }
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(string $id, WeeklyPlanTasksServiceInterface $service)
    {
        try {
            $result = $service->deleteWeeklyPlanTaskById($id);

            return ResponseHandler::success($result, 'Tarea del Plan Semanal Eliminada Correctamente', 200);
        } catch (\Throwable $th) {
            return ResponseHandler::error($th);
        }
    }

    /**
     * Assign the operation date to the given weekly plan tasks.
     */
    public function assignOperationDate(AssignOperationDateRequest $request, WeeklyPlanTasksServiceInterface $service)
    {
        try {
            $data = $request->validated();
            $result = $service->assignOperationDate($data['tasksIds'], $data['operation_date']);

            return ResponseHandler::success($result, 'Fecha de Operación Asignada Correctamente', 200);
        } catch (\Throwable $th) {
            return ResponseHandler::error($th);
        }
    }

    /**
     * Split a weekly plan task into several tasks across different dates, then delete the original task.
     */
    public function splitTask(SplitWeeklyPlanTaskRequest $request, WeeklyPlanTasksServiceInterface $service)
    {
        try {
            $data = $request->validated();
            $result = $service->splitWeeklyPlanTask($data['task_id'], $data['portions']);

            return ResponseHandler::success(WeeklyPlanTaskResource::collection($result), 'Tarea Dividida Correctamente', 201);
        } catch (\Throwable $th) {
            return ResponseHandler::error($th);
        }
    }

    /**
     * Get the packing material items related to the SKU of the given weekly plan task.
     */
    public function packingMaterialItems(string $id, WeeklyPlanTasksServiceInterface $service)
    {
        try {
            $task = $service->getPackingMaterialItemsByTaskId($id);

            return ResponseHandler::success(new WeeklyPlanTaskPackingMaterialItemResource($task), 'Materiales de Empaque Obtenidos Correctamente', 200);
        } catch (\Throwable $th) {
            return ResponseHandler::error($th);
        }
    }

    /**
     * Get the delivered packing material items of a finished task with the suggested quantity to return.
     */
    public function packingMaterialReturnItems(string $id, WeeklyPlanTasksServiceInterface $service)
    {
        try {
            $result = $service->getPackingMaterialReturnItemsByTaskId($id);

            return ResponseHandler::success(WeeklyPlanTaskPackingMaterialReturnItemResource::collection($result['rows']), 'Materiales a devolver obtenidos correctamente', 200);
        } catch (\Throwable $th) {
            return ResponseHandler::error($th);
        }
    }

    /**
     * Download the production control Excel of the given weekly plan task.
     */
    public function exportTemplate(string $id, WeeklyPlanTasksServiceInterface $service)
    {
        try {
            $task = $service->getWeeklyPlanTaskForProductionControl($id);

            return Excel::download(
                new WeeklyPlanTaskProductionControlExport($task),
                WeeklyPlanTaskProductionControlExport::fileName($task)
            );
        } catch (\Throwable $th) {
            return ResponseHandler::error($th);
        }
    }

    /**
     * Start the given weekly plan task.
     */
    public function start(string $id, WeeklyPlanTasksServiceInterface $service)
    {
        try {
            $task = $service->startWeeklyPlanTask($id);

            return ResponseHandler::success(new WeeklyPlanTaskResource($task), 'Tarea Iniciada Correctamente', 200);
        } catch (\Throwable $th) {
            return ResponseHandler::error($th);
        }
    }

    /**
     * End the given weekly plan task.
     */
    public function end(EndWeeklyPlanTaskRequest $request, string $id, WeeklyPlanTasksServiceInterface $service)
    {
        try {
            $data = $request->validated();
            $task = $service->endWeeklyPlanTask($id, $data);

            return ResponseHandler::success(new WeeklyPlanTaskResource($task), 'Tarea Finalizada Correctamente', 200);
        } catch (\Throwable $th) {
            return ResponseHandler::error($th);
        }
    }
}
