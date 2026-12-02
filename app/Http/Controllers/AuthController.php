<?php

namespace App\Http\Controllers;

use App\Helpers\ResponseHandler;
use App\Http\Requests\Auth\LoginRequest;
use App\Http\Resources\Users\AuthUserResource;
use App\Interfaces\Auth\AuthServiceInterface;

class AuthController extends Controller
{
    public function login(LoginRequest $request, AuthServiceInterface $authService)
    {
        try {
            $data = $request->validated();
            $user = $authService->login($data);

            return ResponseHandler::success($user, 'Sesión Iniciada Correctamente', 200);
        } catch (\Throwable $th) {
            return ResponseHandler::error($th);
        }
    }

    public function checkstatus()
    {
        try {

            $user = auth()->user();
         
            return ResponseHandler::success(new AuthUserResource($user), 'Usuario Obtenido Correctamente', 200);
        } catch (\Throwable $th) {
            return ResponseHandler::error($th);
        }
    }
}
