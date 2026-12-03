<?php

namespace App\Http\Resources\Users;

use App\Http\Resources\Permissions\PermissionsResource;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Tymon\JWTAuth\Facades\JWTAuth;

class AuthUserResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $token = JWTAuth::fromUser($this->resource);
        $permissions =$this->resource->permissions;

        $formattedPermissions = $permissions->map(function($permission){
            return $permission->permission->name;
        });

        return [
            'name' => $this->name,
            'role' => $this->role,
            'token' => $token,
            'permissions' => $formattedPermissions
        ];
    }
}
