<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

class RoleSeeder extends Seeder
{
    public const PERMISSIONS = [
        'content.manage', 'portfolio.manage', 'catalog.manage', 'media.manage', 'translations.manage',
        'seo.manage', 'redirects.manage', 'crm.view', 'crm.manage', 'marketing.manage', 'ai.manage',
        'settings.manage', 'users.manage', 'updates.manage', 'backups.manage', 'security.view',
    ];

    public function run(): void
    {
        app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();
        foreach (self::PERMISSIONS as $p) {
            Permission::findOrCreate($p, 'web');
        }
        $map = [
            'super-admin' => self::PERMISSIONS,
            'admin' => array_diff(self::PERMISSIONS, ['updates.manage']),
            'editor' => ['content.manage', 'portfolio.manage', 'catalog.manage', 'media.manage', 'translations.manage', 'seo.manage'],
            'sales' => ['crm.view', 'crm.manage', 'portfolio.manage'],
            'marketing' => ['marketing.manage', 'seo.manage', 'redirects.manage', 'crm.view', 'content.manage', 'media.manage'],
        ];
        foreach ($map as $role => $perms) {
            Role::findOrCreate($role, 'web')->syncPermissions($perms);
        }
    }
}
