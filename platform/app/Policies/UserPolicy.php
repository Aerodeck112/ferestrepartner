<?php

namespace App\Policies;

use App\Models\User;

/** users.manage; a super-admin account can only be changed by a super-admin (Gate::before lets super-admins through). */
class UserPolicy extends PermissionPolicy
{
    protected string $permission = 'users.manage';

    public function update(User $u, ?User $target = null): bool
    {
        return $u->can($this->permission) && ! $target?->hasRole('super-admin');
    }

    public function delete(User $u, ?User $target = null): bool
    {
        return $this->update($u, $target) && ! $target?->is($u);
    }
}
