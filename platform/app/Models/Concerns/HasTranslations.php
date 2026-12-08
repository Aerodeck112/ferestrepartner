<?php

namespace App\Models\Concerns;

use App\Support\Locales;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * Sibling-table translations: Foo -> FooTranslation (foo_id, locale, ...).
 * $model->t('title') returns the field in the current locale, falling back to the default locale.
 */
trait HasTranslations
{
    abstract protected static function translationModel(): string;

    public function translations(): HasMany
    {
        return $this->hasMany(static::translationModel());
    }

    public function translation(?string $locale = null): ?Model
    {
        $locale ??= app()->getLocale();
        $all = $this->relationLoaded('translations') ? $this->translations : $this->translations()->get();

        return $all->firstWhere('locale', $locale) ?? $all->firstWhere('locale', Locales::default());
    }

    public function hasTranslation(string $locale): bool
    {
        $all = $this->relationLoaded('translations') ? $this->translations : $this->translations()->get();

        return $all->contains('locale', $locale);
    }

    public function t(string $field, ?string $locale = null): mixed
    {
        return $this->translation($locale)?->{$field};
    }

    /** Upsert one locale's fields. */
    public function saveTranslation(string $locale, array $data): Model
    {
        return $this->translations()->updateOrCreate(['locale' => $locale], $data);
    }
}
