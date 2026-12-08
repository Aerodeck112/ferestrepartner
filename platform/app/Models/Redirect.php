<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Redirect extends Model
{
    protected $fillable = ['source', 'source_hash', 'target', 'code', 'reason', 'hits', 'last_hit_at', 'is_active'];

    protected $casts = ['last_hit_at' => 'datetime', 'is_active' => 'bool'];

    public static function normalize(string $path): string
    {
        $path = '/'.ltrim(rawurldecode($path), '/');

        return str_contains($path, '?') || str_ends_with($path, '/') || preg_match('/\.[a-z0-9]{2,5}$/i', $path) ? $path : $path.'/';
    }

    protected static function booted(): void
    {
        static::saving(function (Redirect $r) {
            $r->source = static::normalize($r->source);
            $r->source_hash = sha1($r->source);
        });
    }
}
