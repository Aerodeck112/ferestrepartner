<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/** A prospecting list: firms the team wants to work through together (e.g. "Dezvoltatori Mureș 2027"). */
class ProspectList extends Model
{
    protected $fillable = ['name', 'description', 'created_by'];

    public function prospects(): BelongsToMany
    {
        return $this->belongsToMany(Prospect::class, 'prospect_list_items')->withPivot('added_by', 'created_at');
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
