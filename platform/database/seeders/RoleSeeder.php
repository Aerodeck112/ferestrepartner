<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class RoleSeeder extends Seeder
{
    public const PERMISSIONS = [
        'content.manage', 'portfolio.manage', 'catalog.manage', 'media.manage', 'translations.manage',
        'seo.manage', 'redirects.manage', 'crm.view', 'crm.manage', 'marketing.manage', 'ai.manage', 'prospecting.manage', 'prospecting.approve',
        'settings.manage', 'users.manage', 'updates.manage', 'backups.manage', 'security.view',
    ];

    public function run(): void
    {
        app()[PermissionRegistrar::class]->forgetCachedPermissions();
        foreach (self::PERMISSIONS as $p) {
            Permission::findOrCreate($p, 'web');
        }
        $map = [
            'super-admin' => self::PERMISSIONS,
            'admin' => array_diff(self::PERMISSIONS, ['updates.manage']),
            'editor' => ['content.manage', 'portfolio.manage', 'catalog.manage', 'media.manage', 'translations.manage', 'seo.manage'],
            'sales' => ['crm.view', 'crm.manage', 'portfolio.manage', 'prospecting.manage'],
            'marketing' => ['marketing.manage', 'seo.manage', 'redirects.manage', 'crm.view', 'content.manage', 'media.manage'],
        ];
        foreach ($map as $role => $perms) {
            Role::findOrCreate($role, 'web')->syncPermissions($perms);
        }
    }
}
