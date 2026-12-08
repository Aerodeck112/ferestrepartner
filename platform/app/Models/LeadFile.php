<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

class LeadFile extends Model
{
    protected $fillable = ['lead_id', 'disk', 'path', 'original_name', 'mime', 'size'];

    protected static function booted(): void
    {
        static::deleting(fn (LeadFile $f) => Storage::disk($f->disk)->delete($f->path));
    }

    public function lead()
    {
        return $this->belongsTo(Lead::class);
    }
}
