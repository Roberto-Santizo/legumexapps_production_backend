<?php

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\UserPermission;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class PermissionSeeder extends Seeder
{
    /**
     * Renombra los permisos legados y crea los permisos usados por el middleware `permission:` en las rutas.
     * Es idempotente: se puede ejecutar varias veces sin duplicar registros ni perder asignaciones.
     */
    public function run(): void
    {
        DB::transaction(function (): void {
            foreach ($this->legacyRenames() as $oldName => $newName) {
                $this->renamePermission($oldName, $newName);
            }

            foreach ($this->permissions() as $name) {
                Permission::firstOrCreate(['name' => $name]);
            }
        });
    }

    /**
     * Renombra un permiso conservando sus asignaciones; si el nuevo ya existe, mueve las asignaciones y elimina el viejo.
     */
    private function renamePermission(string $oldName, string $newName): void
    {
        $oldPermission = Permission::where('name', $oldName)->first();

        if ($oldPermission === null) {
            return;
        }

        $newPermission = Permission::where('name', $newName)->first();

        if ($newPermission === null) {
            $oldPermission->update(['name' => $newName]);

            return;
        }

        $alreadyAssignedUserIds = UserPermission::where('permission_id', $newPermission->id)->pluck('user_id');

        UserPermission::where('permission_id', $oldPermission->id)
            ->whereNotIn('user_id', $alreadyAssignedUserIds)
            ->update(['permission_id' => $newPermission->id]);

        UserPermission::where('permission_id', $oldPermission->id)->delete();
        $oldPermission->delete();
    }

    /**
     * @return array<string, string>
     */
    private function legacyRenames(): array
    {
        return [
            'see skus' => 'skus.view',
            'see weekly planification' => 'weekly-plans.view',
        ];
    }

    /**
     * @return array<int, string>
     */
    private function permissions(): array
    {
        return [
            'lines.view',
            'lines.manage',
            'positions.view',
            'positions.manage',
            'line-dependencies.view',
            'line-dependencies.manage',

            'capture-fields.view',
            'capture-fields.manage',
            'activities.view',
            'activities.manage',
            'clients.view',
            'clients.manage',

            'skus.view',
            'skus.manage',
            'sku-packing-materials.manage',
            'sku-raw-materials.manage',
            'performances.view',
            'performances.manage',

            'packing-materials.view',
            'packing-materials.manage',
            'raw-materials.view',
            'raw-materials.manage',
            'recipients.view',
            'recipients.manage',
            'packing-material-transactions.view',
            'packing-material-transactions.manage',

            'timeouts.view',
            'timeouts.manage',
            'biometric-queries.view',

            'weekly-plans.view',
            'weekly-plans.manage',
            'weekly-plans.update',
            'draft-weekly-plans.view',
            'draft-weekly-plans.manage',
            'draft-weekly-plans.confirm',

            'weekly-plan-tasks.view',
            'weekly-plan-tasks.manage',
            'weekly-plan-tasks.execute',
            'weekly-plan-tasks.update-status',
            'weekly-plan-tasks.production-control',
            'weekly-plan-task-assistant.use',
            'weekly-plan-task-grn-records.update',

            'dashboards.view',
        ];
    }
}
