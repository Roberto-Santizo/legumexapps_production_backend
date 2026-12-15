<?php

namespace App\Http\Controllers;

use App\Helpers\ResponseHandler;
use App\Http\Requests\Recipients\CreateRecipientRequest;
use App\Http\Requests\Recipients\UpdateRecipientRequest;
use App\Http\Resources\Recipients\PaginatedRecipientsResource;
use App\Http\Resources\Recipients\RecipientResource;
use App\Interfaces\Recipients\RecipientsServiceInterface;
use Illuminate\Http\Request;

class RecipientsController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(Request $request, RecipientsServiceInterface $service)
    {
        try {
            $limit = $request->query('limit');
            $response = $service->getRecipients($limit, $request);

            $data = $limit ? new PaginatedRecipientsResource($response) : RecipientResource::collection($response);

            return ResponseHandler::success($data, 'Recipientes Obtenidos Correctamente', 200);
        } catch (\Throwable $th) {
            return ResponseHandler::error($th);
        }
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(CreateRecipientRequest $request, RecipientsServiceInterface $service)
    {
        try {
            $data = $request->validated();
            $response = $service->createRecipient($data, $request->user());

            return ResponseHandler::success(new RecipientResource($response), 'Recipiente Creado Correctamente', 201);
        } catch (\Throwable $th) {
            return ResponseHandler::error($th);
        }
    }

    /**
     * Display the specified resource.
     */
    public function show(string $id, RecipientsServiceInterface $service)
    {
        try {
            $response = $service->getRecipientById($id);

            return ResponseHandler::success(new RecipientResource($response), 'Recipiente Obtenido Correctamente', 200);
        } catch (\Throwable $th) {
            return ResponseHandler::error($th);
        }
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(UpdateRecipientRequest $request, string $id, RecipientsServiceInterface $service)
    {
        try {
            $data = $request->validated();
            $response = $service->updateRecipientById($id, $data);

            return ResponseHandler::success($response, 'Recipiente Actualizado Correctamente', 200);
        } catch (\Throwable $th) {
            return ResponseHandler::error($th);
        }
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(string $id, RecipientsServiceInterface $service)
    {
        try {
            $response = $service->deleteRecipientById($id);

            return ResponseHandler::success($response, 'Recipiente Eliminado Correctamente', 200);
        } catch (\Throwable $th) {
            return ResponseHandler::error($th);
        }
    }
}
