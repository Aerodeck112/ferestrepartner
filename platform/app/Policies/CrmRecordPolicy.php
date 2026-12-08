<?php

namespace App\Policies;

use App\Models\User;

/**
 * Contacts, companies, opportunities, execution projects and communications: same rules as the requests —
 * read with crm.view, change with crm.manage, erase for good (GDPR) only admins.
 */
class CrmRecordPolicy
{
    public function viewAny(User $u): bool { return $u->can('crm.view'); }
    public function view(User $u): bool { return $u->can('crm.view'); }
    public function create(User $u): bool { return $u->can('crm.manage'); }
    public function update(User $u): bool { return $u->can('crm.manage'); }
    public function delete(User $u): bool { return $u->can('crm.manage'); }
    public function deleteAny(User $u): bool { return $u->can('crm.manage'); }
    public function restore(User $u): bool { return $u->can('crm.manage'); }
    public function restoreAny(User $u): bool { return $u->can('crm.manage'); }
    public function forceDelete(User $u): bool { return $u->hasAnyRole(['super-admin', 'admin']); }
    public function forceDeleteAny(User $u): bool { return $u->hasAnyRole(['super-admin', 'admin']); }
    public function associate(User $u): bool { return $u->can('crm.manage'); }
    public function dissociate(User $u): bool { return $u->can('crm.manage'); }
}
