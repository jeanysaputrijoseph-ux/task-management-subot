<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use RuntimeException;

class SuperAdminSeeder extends Seeder
{
    public function run(): void
    {
        $admin = config('admin.super_admin');

        if (
            blank($admin['username'])
            || ! filter_var($admin['email'], FILTER_VALIDATE_EMAIL)
            || ! is_string($admin['password'])
            || strlen($admin['password']) < 12
        ) {
            throw new RuntimeException('Set SUPER_ADMIN_USERNAME, SUPER_ADMIN_EMAIL and a SUPER_ADMIN_PASSWORD of at least 12 characters before seeding.');
        }

        User::query()->updateOrCreate(
            ['email' => $admin['email']],
            [
                'name' => $admin['name'],
                'username' => $admin['username'],
                'password' => Hash::make($admin['password']),
                'role' => 'super_admin',
                'branch_id' => null,
            ],
        );
    }
}
