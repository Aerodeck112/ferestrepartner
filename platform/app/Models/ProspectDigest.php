<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** One run of the automatic prospecting: the county searched, what was found, and the suggestion e-mail sent to the office. */
class ProspectDigest extends Model
{
    protected $fillable = ['county', 'categories', 'requests', 'added', 'sites_checked', 'emails_found', 'proposal_ids', 'recipients', 'sent_at', 'error'];

    protected $casts = ['categories' => 'array', 'proposal_ids' => 'array', 'sent_at' => 'datetime'];

    public function proposals(): HasMany
    {
        return $this->hasMany(ProspectProposal::class, 'digest_id');
    }
}
