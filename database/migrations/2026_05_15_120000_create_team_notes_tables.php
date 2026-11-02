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
        Schema::create('team_notes', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('admin_id');
            $table->unsignedBigInteger('created_by');
            $table->longText('content');
            $table->json('attachments')->nullable();
            $table->boolean('pinned')->default(false);
            $table->softDeletes();
            $table->timestamps();

            $table->foreign('admin_id')->references('id')->on('users')->onDelete('cascade');
            $table->foreign('created_by')->references('id')->on('users')->onDelete('cascade');
            $table->index(['admin_id', 'created_at']);
        });

        Schema::create('team_note_histories', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('team_note_id')->nullable();
            $table->unsignedBigInteger('admin_id');
            $table->unsignedBigInteger('changed_by');
            $table->string('action', 32);
            $table->longText('content')->nullable();
            $table->json('attachments')->nullable();
            $table->timestamps();

            $table->foreign('admin_id')->references('id')->on('users')->onDelete('cascade');
            $table->foreign('changed_by')->references('id')->on('users')->onDelete('cascade');
            $table->index(['team_note_id', 'created_at']);
            $table->index(['admin_id', 'created_at']);
        });

        app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();

        $permissions = [
            'team_notes.view',
            'team_notes.create',
            'team_notes.edit',
            'team_notes.delete',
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
        Schema::dropIfExists('team_note_histories');
        Schema::dropIfExists('team_notes');

        $permissions = [
            'team_notes.view',
            'team_notes.create',
            'team_notes.edit',
            'team_notes.delete',
        ];

        foreach ($permissions as $permission) {
            Permission::where('name', $permission)->delete();
        }
    }
};
