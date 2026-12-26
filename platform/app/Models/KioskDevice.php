<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A showroom tablet running the Ferestre Partner app. Only the hash of its key is kept. */
class KioskDevice extends Model
{
    protected $guarded = ['id'];

    protected $hidden = ['token_hash'];

    protected function casts(): array
    {
        return ['charging' => 'boolean', 'owner' => 'boolean', 'last_seen_at' => 'datetime'];
    }

    public function commands(): HasMany
    {
        return $this->hasMany(KioskCommand::class);
    }

    /** It reports every minute; three missed reports mean it is off, asleep or without Wi-Fi. */
    public function online(): bool
    {
        return $this->last_seen_at !== null && $this->last_seen_at->gt(now()->subMinutes(3));
    }

    public static function findByToken(?string $token): ?self
    {
        return $token && strlen($token) >= 32 ? self::where('token_hash', hash('sha256', $token))->first() : null;
    }
}
