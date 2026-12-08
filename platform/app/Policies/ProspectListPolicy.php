<?php

namespace App\Policies;

class ProspectListPolicy extends PermissionPolicy
{
    protected string $permission = 'prospecting.manage';
}
