<?php

namespace App\Policies;

use App\Models\User;

/** Every admin action on a model requires one permission (spatie/laravel-permission); super-admin passes Gate::before. */
abstract class PermissionPolicy
{
    protected string $permission;

    public function __call(string $ability, array $args): bool
    {
        return $args[0] instanceof User && $args[0]->can($this->permission);
    }

    public function viewAny(User $u): bool { return $u->can($this->permission); }
    public function view(User $u): bool { return $u->can($this->permission); }
    public function create(User $u): bool { return $u->can($this->permission); }
    public function update(User $u): bool { return $u->can($this->permission); }
    public function delete(User $u): bool { return $u->can($this->permission); }
    public function deleteAny(User $u): bool { return $u->can($this->permission); }
    public function restore(User $u): bool { return $u->can($this->permission); }
    public function restoreAny(User $u): bool { return $u->can($this->permission); }
    public function forceDelete(User $u): bool { return $u->hasAnyRole(['super-admin', 'admin']) && $u->can($this->permission); }
    public function forceDeleteAny(User $u): bool { return $u->hasAnyRole(['super-admin', 'admin']) && $u->can($this->permission); }
    public function reorder(User $u): bool { return $u->can($this->permission); }
}
