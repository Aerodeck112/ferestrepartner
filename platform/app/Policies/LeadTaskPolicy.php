<?php

namespace App\Policies;

use App\Models\LeadTask;
use App\Models\User;

/** Tasks follow the CRM permissions; anyone in the CRM can tick off their own task. */
class LeadTaskPolicy
{
    public function viewAny(User $u): bool { return $u->can('crm.view'); }
    public function view(User $u): bool { return $u->can('crm.view'); }
    public function create(User $u): bool { return $u->can('crm.manage'); }
    public function update(User $u, LeadTask $t): bool { return $u->can('crm.manage') || $t->assigned_to === $u->id; }
    public function delete(User $u): bool { return $u->can('crm.manage'); }
    public function deleteAny(User $u): bool { return $u->can('crm.manage'); }
}
