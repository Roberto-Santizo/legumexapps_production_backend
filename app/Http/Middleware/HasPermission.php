<?php

namespace App\Http\Middleware;

use App\Errors\ForbiddenError;
use App\Helpers\ResponseHandler;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class HasPermission
{
    /**
     * Permite el acceso si el usuario es admin o posee al menos uno de los permisos indicados.
     *
     * Uso: ->middleware('permission:skus.view,skus.manage')
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next, string ...$permissions): Response
    {
        $user = auth()->user();

        if ($user->role === 'admin') {
            return $next($request);
        }

        $hasPermission = $user->permissions()
            ->whereHas('permission', fn ($query) => $query->whereIn('name', $permissions))
            ->exists();

        if (! $hasPermission) {
            return ResponseHandler::error(new ForbiddenError('No tiene permisos para acceder a este recurso'));
        }

        return $next($request);
    }
}
