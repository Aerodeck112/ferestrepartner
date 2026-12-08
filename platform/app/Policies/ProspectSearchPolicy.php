<?php

namespace App\Policies;

use App\Models\User;

/** Search history is read-only. */
class ProspectSearchPolicy
{
    public function viewAny(User $u): bool
    {
        return $u->can('prospecting.manage');
    }

    public function view(User $u): bool
    {
        return $u->can('prospecting.manage');
    }

    public function create(): bool
    {
        return false;
    }

    public function update(): bool
    {
        return false;
    }

    public function delete(): bool
    {
        return false;
    }

    public function deleteAny(): bool
    {
        return false;
    }
}
