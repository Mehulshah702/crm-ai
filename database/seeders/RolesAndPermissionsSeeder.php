<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Role;
use Spatie\Permission\Models\Permission;

class RolesAndPermissionsSeeder extends Seeder
{
    public function run()
    {
        // Reset cached roles and permissions
        app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();

        // Define permissions grouped by module
        $permissionsByModule = [
            'category' => [
                'category.create',
                'category.view',
                'category.edit',
                'category.delete',
            ],
            'product' => [
                'product.create',
                'product.view',
                'product.edit',
                'product.delete',
            ],
            'contact' => [
                'contact.create',
                'contact.view',
                'contact.edit',
                'contact.delete',
                'contact.source.create',
                'contact.source.view',
                'contact.source.edit',
                'contact.source.delete',
                'contact.type.create',
                'contact.type.view',
                'contact.type.edit',
                'contact.type.delete',
                'contact.transport.create',
                'contact.transport.view',
                'contact.transport.edit',
                'contact.transport.delete',
                'contact.branding.create',
                'contact.branding.view',
                'contact.branding.edit',
                'contact.branding.delete',
            ],
            'profile' => [
                'profile.view',
                'profile.update',
            ],
          'user' => [
                'user.create',
                'user.view',
                'user.update',
                'user.delete',
            ],
            'role' => [
                'role.create',
                'role.view',
                'role.update',
                'role.delete',
            ],
            'dashboard' => [
                'dashboard.view',
            ],
            'pipeline' => [
                'pipeline.view',
                'pipeline.create',
                'pipeline.edit',
                'pipeline.delete',
                'pipeline.automation.view',
            ],
            'pipeline_stage' => [
                'pipeline.stage.create',
                'pipeline.stage.update',
                'pipeline.stage.delete',
                'pipeline.stage.change-position',
            ],
            'lead' => [
                'lead.view',
                'lead.create',
                'lead.edit',
                'lead.delete',
                'lead.assign',
                'lead.tag.view',
                'lead.tag.create',
                'lead.tag.edit',
                'lead.tag.delete',
                'lead.call_outcome.view',
                'lead.call_outcome.create',
                'lead.call_outcome.edit',
                'lead.call_outcome.delete',
            ],
             'formula' => [
                'formula.rule.view',
                'formula.rule.create',
                'formula.rule.edit',
                'formula.rule.delete',
            ],
            'datasource' => [
                'datasource.create',
                'datasource.view',
                'datasource.edit',
                'datasource.delete',
            ],
            'team_notes' => [
                'team_notes.view',
                'team_notes.create',
                'team_notes.edit',
                'team_notes.delete',
            ],
            'tip' => [
                'tip.view',
                'tip.create',
                'tip.edit',
                'tip.delete',
            ],
            'sms' => [
                'sms.view',
                'sms.create',
                'sms.edit',
                'sms.delete',
            ],
            'bulk_sms' => [
                'bulk_sms.view',
                'bulk_sms.create',
                'bulk_sms.delete',
            ],
            'bulk_whatsapp' => [
                'bulk_whatsapp.view',
                'bulk_whatsapp.create',
                'bulk_whatsapp.delete',
            ],
            'bulk_email' => [
                'bulk_email.view',
                'bulk_email.create',
                'bulk_email.delete',
            ],
            'notification' => [
                'notification.view',
            ],
        ];

        // Create all permissions
        $allPermissions = [];
        foreach ($permissionsByModule as $module => $permissions) {
            foreach ($permissions as $permission) {
                $allPermissions[] = $permission;
                Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'web']);
            }
        }

        // Create roles and assign created permissions

        // Super Admin gets all permissions
        // $superAdmin = Role::firstOrCreate(['name' => 'Super Admin', 'guard_name' => 'web']);
        // $superAdmin->givePermissionTo(Permission::all());

        // Admin gets all permissions by default except role deletion maybe? Let's just give all to Admin, or whatever developer wants. The rules say "Admin can ONLY: Create roles, Assign permissions to roles, Assign roles to users", wait, the rule actually said:
        // "Permissions are NOT created by admin. Permissions are predefined by developer (via seeder/config). Admin can ONLY: Create roles, Assign permissions to roles, Assign roles to users".
        // It implies the Admin manages roles. Since we're giving all permissions to Super Admin, let's give Admin basic ones as an example, but the admin can assign permissions to roles through the UI.
        $admin = Role::firstOrCreate(['name' => 'Admin', 'guard_name' => 'web']);
        $admin->givePermissionTo($allPermissions);

        $user = Role::firstOrCreate(['name' => 'Employee', 'guard_name' => 'web']);
        $user->givePermissionTo([
            'dashboard.view',
        ]);

        $user = Role::firstOrCreate(['name' => 'Manager', 'guard_name' => 'web']);
        $user->givePermissionTo([
            'dashboard.view',
            'category.create',
            'category.view',
            'category.edit',
            'category.delete',
            'product.create',
            'product.view',
            'product.edit',
            'product.delete',
        ]);
        

        // Setu Pro modules (Chats, WhatsApp Lite, Lead Mail, Integrations, Setu AI, Insights, Telecaller)
        \App\SetuPro\Services\Perm::seedDefaults();
    }
}
