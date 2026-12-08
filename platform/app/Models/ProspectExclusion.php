<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A Google place the team turned down: only its place ID is kept, so later searches skip it. */
class ProspectExclusion extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['place_id', 'reason', 'user_id'];
}
