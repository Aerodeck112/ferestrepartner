<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ProjectTranslation extends Model
{
    protected $fillable = ['project_id', 'locale', 'title', 'slug', 'summary', 'description', 'building_type',
        'systems_used', 'services', 'meta_title', 'meta_description'];
}
