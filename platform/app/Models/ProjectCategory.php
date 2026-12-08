<?php

namespace App\Models;

use App\Models\Concerns\HasTranslations;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ProjectCategory extends Model
{
    use HasTranslations;

    protected $fillable = ['key', 'sort'];

    protected static function translationModel(): string
    {
        return ProjectCategoryTranslation::class;
    }

    public function projects(): HasMany
    {
        return $this->hasMany(Project::class);
    }

    public function name(?string $locale = null): string
    {
        return (string) $this->t('name', $locale);
    }
}
