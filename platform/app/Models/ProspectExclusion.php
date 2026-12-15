<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A firm not to be proposed again: a Google place the team turned down (only its place ID is kept), a firm that was
 * already written to, or one that asked not to be contacted (its site domain and e-mail address).
 */
class ProspectExclusion extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['place_id', 'domain', 'email', 'reason', 'user_id'];

    /** Is any of these (Google place, site domain, e-mail) on the list? */
    public static function covers(?string $placeId, ?string $domain, ?string $email): bool
    {
        if (blank($placeId) && blank($domain) && blank($email)) {
            return false;
        }

        static $full = null; // before the database update (no domain/email columns yet), only Google places are checked
        $full ??= \Illuminate\Support\Facades\Schema::hasColumn('prospect_exclusions', 'domain');
        if (! $full) {
            return filled($placeId) && static::where('place_id', $placeId)->exists();
        }

        return static::query()->where(function ($q) use ($placeId, $domain, $email) {
            $q->whereRaw('1 = 0');
            filled($placeId) && $q->orWhere('place_id', $placeId);
            filled($domain) && $q->orWhere('domain', mb_strtolower($domain));
            filled($email) && $q->orWhere('email', mb_strtolower($email));
        })->exists();
    }

    /** Remember a firm so that it is not proposed or written to again. */
    public static function remember(\App\Models\Prospect $p, string $reason): void
    {
        static::create(['place_id' => $p->source === 'google_places' && $p->source_ref && ! static::where('place_id', $p->source_ref)->exists() ? $p->source_ref : null,
            'domain' => $p->domain, 'email' => $p->email, 'reason' => mb_substr($reason, 0, 190), 'user_id' => auth()->id()]);
    }
}
