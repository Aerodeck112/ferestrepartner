<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ProjectCategoryTranslation extends Model
{
    protected $fillable = ['project_category_id', 'locale', 'name'];
}
