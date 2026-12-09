<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Creates the first admin account from ADMIN_EMAIL and ADMIN_PASSWORD in .env.
     * Change the password after the first login (Users > Edit).
     */
    public function run(): void
    {
        $password = env('ADMIN_PASSWORD') ?: throw new \RuntimeException('Set ADMIN_PASSWORD in .env before seeding.');

        User::updateOrCreate(
            ['email' => env('ADMIN_EMAIL', 'admin@pcg.local')],
            ['name' => 'System Administrator', 'password' => $password, 'role' => 'admin', 'is_active' => true],
        );
    }
}
