<?php

namespace App\Policies;

use App\Models\AiSuggestion;
use App\Models\User;

/** A suggestion is handled by whoever may edit what it changes: translations, local pages, descriptions for Google. */
class AiSuggestionPolicy
{
    public function viewAny(User $u): bool
    {
        return AiSuggestion::kindsFor($u) !== [];
    }

    public function view(User $u, AiSuggestion $s): bool
    {
        return AiSuggestion::allowed($u, $s->kind);
    }

    public function create(): bool
    {
        return false; // suggestions are started from the page, the local page or the Translation Manager
    }

    public function update(): bool
    {
        return false; // edited only through „Aplică” (the review form)
    }

    public function apply(User $u, AiSuggestion $s): bool
    {
        return $s->status === 'pending' && AiSuggestion::allowed($u, $s->kind);
    }

    public function delete(User $u, AiSuggestion $s): bool
    {
        return AiSuggestion::allowed($u, $s->kind);
    }

    public function deleteAny(User $u): bool
    {
        return $this->viewAny($u);
    }
}
