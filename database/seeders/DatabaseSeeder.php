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
     *
     * Usa firstOrCreate para que sea seguro correrlo en cada deploy (release
     * phase de Heroku) sin romper por el email único si ya existen.
     */
    public function run(): void
    {
        User::firstOrCreate(
            ['email' => 'admin@ventasenlaces.local'],
            ['name' => 'Administrador', 'password' => bcrypt('changeme123'), 'role' => UserRole::Admin],
        );

        User::firstOrCreate(
            ['email' => 'vendedor1@ventasenlaces.local'],
            ['name' => 'Vendedor 1', 'password' => bcrypt('changeme123'), 'role' => UserRole::Seller],
        );

        User::firstOrCreate(
            ['email' => 'vendedor2@ventasenlaces.local'],
            ['name' => 'Vendedor 2', 'password' => bcrypt('changeme123'), 'role' => UserRole::Seller],
        );
    }
}
