<?php

namespace App\Policies;

use App\Models\ProspectProposal;
use App\Models\User;

/**
 * The team writes proposals; only someone with prospecting.approve (administrators) approves them (brief §15:
 * every commercial message goes through the administrator). An approved text cannot be edited without approval again.
 */
class ProspectProposalPolicy
{
    public function viewAny(User $u): bool
    {
        return $u->can('prospecting.manage') || $u->can('prospecting.approve');
    }

    public function view(User $u): bool
    {
        return $this->viewAny($u);
    }

    public function create(User $u): bool
    {
        return $u->can('prospecting.manage');
    }

    public function update(User $u, ProspectProposal $p): bool
    {
        return $u->can('prospecting.manage') && in_array($p->status, ['draft', 'pending', 'rejected'], true);
    }

    public function delete(User $u, ProspectProposal $p): bool
    {
        return $u->can('prospecting.manage') && $p->status !== 'sent';
    }

    public function deleteAny(User $u): bool
    {
        return $u->can('prospecting.manage');
    }

    public function approve(User $u, ProspectProposal $p): bool
    {
        return $u->can('prospecting.approve') && in_array($p->status, ['draft', 'pending'], true);
    }

    public function markSent(User $u, ProspectProposal $p): bool
    {
        return $u->can('prospecting.manage') && $p->status === 'approved';
    }
}
