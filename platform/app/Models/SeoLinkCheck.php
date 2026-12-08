<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SeoLinkCheck extends Model
{
    public $timestamps = false;

    protected $fillable = ['url', 'url_hash', 'status', 'error', 'checked_at'];

    protected $casts = ['checked_at' => 'datetime'];
}
