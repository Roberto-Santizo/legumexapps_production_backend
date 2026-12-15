<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Laravel\Ai\Concerns\HasConversations;
use Tymon\JWTAuth\Contracts\JWTSubject;

#[Fillable(['name', 'email', 'password', 'role', 'username'])]
#[Hidden(['password'])]

class User extends Authenticatable implements JWTSubject
{
    use HasConversations, HasFactory;

    public function permissions()
    {
        return $this->hasMany(UserPermission::class);
    }

    /**
     * Admins have every permission; any other user needs at least one of the given permissions.
     */
    public function hasAnyPermission(string ...$names): bool
    {
        if ($this->role === 'admin') {
            return true;
        }

        return $this->permissions()
            ->whereHas('permission', fn ($query) => $query->whereIn('name', $names))
            ->exists();
    }

    public function getJWTIdentifier()
    {
        return $this->getKey();
    }

    public function getJWTCustomClaims()
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'username' => $this->username,
            'role' => $this->role,
        ];
    }
}
