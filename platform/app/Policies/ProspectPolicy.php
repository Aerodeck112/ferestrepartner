<?php

namespace App\Policies;

class ProspectPolicy extends PermissionPolicy
{
    protected string $permission = 'prospecting.manage';
}
