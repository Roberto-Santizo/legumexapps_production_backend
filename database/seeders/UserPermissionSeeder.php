<?php

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\User;
use App\Models\UserPermission;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class UserPermissionSeeder extends Seeder
{
    /**
     * Asigna los permisos de database/seeders/data/users/user_permissions.json.
     * Usuarios y permisos se referencian por username y nombre, porque sus ids no son estables.
     * Requiere que UserSeeder y PermissionSeeder se hayan ejecutado antes.
     */
    public function run(): void
    {
        $userIds = User::pluck('id', 'username');
        $permissionIds = Permission::pluck('id', 'name');

        DB::transaction(function () use ($userIds, $permissionIds): void {
            foreach ($this->assignments() as $assignment) {
                $userId = $userIds[$assignment['username']]
                    ?? throw new RuntimeException("Usuario no encontrado: {$assignment['username']}");

                foreach ($assignment['permissions'] as $permissionName) {
                    $permissionId = $permissionIds[$permissionName]
                        ?? throw new RuntimeException("Permiso no encontrado: {$permissionName}");

                    UserPermission::firstOrCreate([
                        'user_id' => $userId,
                        'permission_id' => $permissionId,
                    ]);
                }
            }
        });
    }

    /**
     * @return array<int, array{username: string, permissions: array<int, string>}>
     */
    private function assignments(): array
    {
        return json_decode(
            file_get_contents(database_path('seeders/data/users/user_permissions.json')),
            true,
            flags: JSON_THROW_ON_ERROR
        );
    }
}
