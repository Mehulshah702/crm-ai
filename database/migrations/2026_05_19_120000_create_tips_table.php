<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tips', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('stage_id');
            $table->unsignedBigInteger('admin_id');
            $table->unsignedBigInteger('created_by');
            $table->string('title');
            $table->longText('content')->nullable();
            $table->timestamps();

            $table->foreign('stage_id')->references('id')->on('pipleline_stages')->onDelete('cascade');
            $table->foreign('admin_id')->references('id')->on('users')->onDelete('cascade');
            $table->foreign('created_by')->references('id')->on('users')->onDelete('cascade');
            $table->index(['stage_id', 'created_at']);
            $table->index(['admin_id', 'created_at']);
        });

        app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();

        $permissions = [
            'tip.view',
            'tip.create',
            'tip.edit',
            'tip.delete',
        ];

        foreach ($permissions as $permission) {
            Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'web']);
        }

        Role::where('name', 'Admin')->get()->each(function ($role) use ($permissions) {
            $role->givePermissionTo($permissions);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tips');

        $permissions = [
            'tip.view',
            'tip.create',
            'tip.edit',
            'tip.delete',
        ];

        foreach ($permissions as $permission) {
            Permission::where('name', $permission)->delete();
        }
    }
};
