<?php

namespace Database\Seeders;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     *
     * Contraseña temporal para los 3: "changeme123" — deben cambiarla desde
     * Perfil apenas inicien sesión por primera vez.
     */
    public function run(): void
    {
        User::factory()->create([
            'name' => 'Administrador',
            'email' => 'admin@ventasenlaces.local',
            'password' => bcrypt('changeme123'),
            'role' => UserRole::Admin,
        ]);

        User::factory()->create([
            'name' => 'Vendedor 1',
            'email' => 'vendedor1@ventasenlaces.local',
            'password' => bcrypt('changeme123'),
            'role' => UserRole::Seller,
        ]);

        User::factory()->create([
            'name' => 'Vendedor 2',
            'email' => 'vendedor2@ventasenlaces.local',
            'password' => bcrypt('changeme123'),
            'role' => UserRole::Seller,
        ]);
    }
}
