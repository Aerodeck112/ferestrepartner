<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A passage of approved site content, indexed for Partner AI's search (rebuilt by fp:ai-index). */
class AiChunk extends Model
{
    protected $fillable = ['source', 'ref', 'locale', 'title', 'url', 'body', 'terms'];
}
