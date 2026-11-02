<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
class CategoryPermissionSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $permissions = [
            'category.create',
            'category.view',
            'category.edit',
            'category.delete',
        ];
        foreach ($permissions as $permission) {
            Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'web']);
        }
    }
       /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        $permissions = [
            'category.create',
            'category.view',
            'category.edit',
            'category.delete',
        ];

        \Spatie\Permission\Models\Permission::whereIn('name', $permissions)->delete();
    }
}
