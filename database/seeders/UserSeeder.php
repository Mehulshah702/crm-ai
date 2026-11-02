<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use App\Models\User;

class UserSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        // Reset cached roles and permissions
        app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();

        // Create Super Admin
        $superAdmin = User::updateOrCreate(
            ['email' => 'superadmin@gmail.com'],
            [
                'name' => 'Super Admin',
                'password' => Hash::make('password'),
                'is_super_admin' => true,
            ]
        );
        // $superAdmin->assignRole('Super Admin');

        // Create Normal Admin
        $admin = User::updateOrCreate(
            ['email' => 'admin@gamil.com'],
            [
                'name' => 'Admin User',
                'password' => Hash::make('password'),
                'is_super_admin' => false,
                'admin_id' => null, // Will update after creation to its own ID if needed, but wait.
                'created_by' => $superAdmin->id,
            ]
        );
        $admin->admin_id = $admin->id;
        $admin->save();
        $admin->assignRole('Admin');

        // Create 5 Employees
        for ($i = 1; $i <= 5; $i++) {
            $employee = User::updateOrCreate(
                ['email' => "employee{$i}@gmail.com"],
                [
                    'name' => "Employee {$i}",
                    'password' => Hash::make('password'),
                    'is_super_admin' => false,
                    'admin_id' => $admin->id,
                    'created_by' => $admin->id,
                ]
            );
            $employee->assignRole('Employee');
        }
    }
}
