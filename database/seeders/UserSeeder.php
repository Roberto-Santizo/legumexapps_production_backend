<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class UserSeeder extends Seeder
{
    /**
     * Crea los usuarios de database/seeders/data/users/users.json, identificados por username.
     * Es idempotente: actualiza nombre y rol de los existentes sin tocar su contraseña;
     * los nuevos reciben la contraseña de SEED_USER_PASSWORD (por defecto "password").
     */
    public function run(): void
    {
        $password = Hash::make(env('SEED_USER_PASSWORD', 'password'));

        DB::transaction(function () use ($password): void {
            foreach ($this->users() as $userData) {
                $user = User::firstOrNew(['username' => $userData['username']]);

                $user->fill([
                    'name' => $userData['name'],
                    'role' => $userData['role'],
                ]);

                if (! $user->exists) {
                    $user->password = $password;
                }

                $user->save();
            }
        });
    }

    /**
     * @return array<int, array{id: int, name: string, username: string, role: string}>
     */
    private function users(): array
    {
        return json_decode(
            file_get_contents(database_path('seeders/data/users/users.json')),
            true,
            flags: JSON_THROW_ON_ERROR
        );
    }
}
