<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One automatic search: who ran it, with which filters, and what it brought. */
class ProspectSearch extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['user_id', 'provider', 'query', 'params', 'requests', 'found', 'added', 'known', 'in_crm', 'excluded', 'ok', 'error'];

    protected $casts = ['params' => 'array', 'ok' => 'bool'];

    protected $attributes = ['ok' => true, 'requests' => 0, 'found' => 0, 'added' => 0, 'known' => 0, 'in_crm' => 0, 'excluded' => 0];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
