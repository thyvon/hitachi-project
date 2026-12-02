<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        PermissionSeeder::seed();

        $admin = User::query()->firstOrCreate(
            ['email' => 'admin@hitachi.local'],
            [
                'name' => 'Administrator',
                'password' => 'password',
                'is_active' => true,
                'email_verified_at' => now(),
            ],
        );

        $admin->syncRoles(['admin']);

        $this->call(ApprovalsSeeder::class);
    }
}
