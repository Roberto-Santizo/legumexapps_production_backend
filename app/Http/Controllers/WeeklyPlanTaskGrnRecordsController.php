<?php

namespace App\Http\Controllers;

use App\Helpers\ResponseHandler;
use App\Http\Requests\WeeklyPlanTaskGrnRecords\CloseWeeklyPlanTaskGrnRecordRequest;
use App\Http\Requests\WeeklyPlanTaskGrnRecords\CreateWeeklyPlanTaskGrnRecordRequest;
use App\Http\Requests\WeeklyPlanTaskGrnRecords\UpdateWeeklyPlanTaskGrnRecordRequest;
use App\Http\Resources\WeeklyPlanTaskGrnRecords\WeeklyPlanTaskGrnRecordResource;
use App\Http\Resources\WeeklyPlanTaskGrnRecords\WeeklyPlanTaskProductSummaryResource;
use App\Interfaces\WeeklyPlanTaskGrnRecords\WeeklyPlanTaskGrnRecordsServiceInterface;
use Illuminate\Http\Request;

class WeeklyPlanTaskGrnRecordsController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(Request $request, WeeklyPlanTaskGrnRecordsServiceInterface $service)
    {
        try {
            $grnRecords = $service->getWeeklyPlanTaskGrnRecords($request);

            return ResponseHandler::success(WeeklyPlanTaskGrnRecordResource::collection($grnRecords), 'Registros GRN Obtenidos Correctamente', 200);
        } catch (\Throwable $th) {
            return ResponseHandler::error($th);
        }
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(CreateWeeklyPlanTaskGrnRecordRequest $request, WeeklyPlanTaskGrnRecordsServiceInterface $service)
    {
        try {
            $data = $request->validated();
            $grnRecord = $service->createWeeklyPlanTaskGrnRecord($data);

            return ResponseHandler::success(new WeeklyPlanTaskGrnRecordResource($grnRecord->load(['user', 'closedBy', 'products'])), 'Registro GRN Creado Correctamente', 201);
        } catch (\Throwable $th) {
            return ResponseHandler::error($th);
        }
    }

    /**
     * Display the specified resource.
     */
    public function show(string $id, WeeklyPlanTaskGrnRecordsServiceInterface $service)
    {
        try {
            $grnRecord = $service->getWeeklyPlanTaskGrnRecordById($id);

            return ResponseHandler::success(new WeeklyPlanTaskGrnRecordResource($grnRecord), 'Registro GRN Obtenido Correctamente', 200);
        } catch (\Throwable $th) {
            return ResponseHandler::error($th);
        }
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(UpdateWeeklyPlanTaskGrnRecordRequest $request, string $id, WeeklyPlanTaskGrnRecordsServiceInterface $service)
    {
        try {
            $data = $request->validated();
            $service->updateWeeklyPlanTaskGrnRecordById($data, $id);

            return ResponseHandler::success(null, 'Registro GRN Actualizado Correctamente', 200);
        } catch (\Throwable $th) {
            return ResponseHandler::error($th);
        }
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(string $id, WeeklyPlanTaskGrnRecordsServiceInterface $service)
    {
        try {
            $service->deleteWeeklyPlanTaskGrnRecordById($id);

            return ResponseHandler::success(null, 'Registro GRN Eliminado Correctamente', 200);
        } catch (\Throwable $th) {
            return ResponseHandler::error($th);
        }
    }

    /**
     * Close the GRN capturing its applied raw material and rejected pounds.
     */
    public function close(CloseWeeklyPlanTaskGrnRecordRequest $request, string $id, WeeklyPlanTaskGrnRecordsServiceInterface $service)
    {
        try {
            $data = $request->validated();
            $grnRecord = $service->closeWeeklyPlanTaskGrnRecordById($data, $id);

            return ResponseHandler::success(new WeeklyPlanTaskGrnRecordResource($grnRecord), 'Registro GRN Cerrado Correctamente', 200);
        } catch (\Throwable $th) {
            return ResponseHandler::error($th);
        }
    }

    /**
     * TOTAL row of the GRN table and production by raw material of a product task.
     */
    public function productSummary(string $id, WeeklyPlanTaskGrnRecordsServiceInterface $service)
    {
        try {
            $summary = $service->getWeeklyPlanTaskProductSummary($id);

            return ResponseHandler::success(new WeeklyPlanTaskProductSummaryResource($summary), 'Resumen de Producción Obtenido Correctamente', 200);
        } catch (\Throwable $th) {
            return ResponseHandler::error($th);
        }
    }
}
