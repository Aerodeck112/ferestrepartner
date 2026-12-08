<?php

namespace App\Services;

use App\Models\Media;
use App\Models\Project;
use App\Support\Locales;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Maps the admin "Lucrare" form to the database: base fields, one translation per language, and the ordered photo list.
 * Photos arrive as paths on the "media" disk (FileUpload); new paths become Media rows with responsive variants.
 */
class ProjectSaver
{
    public function __construct(protected MediaService $media) {}

    public const TR_FIELDS = ['title', 'slug', 'summary', 'description', 'building_type', 'systems_used', 'services', 'meta_title', 'meta_description'];

    public function fill(Project $project): array
    {
        $project->loadMissing(['translations', 'media']);
        $data = $project->only((new Project)->getFillable());
        foreach ($project->translations as $t) {
            $data['tr'][$t->locale] = $t->only(self::TR_FIELDS);
        }
        $data['photos'] = $project->media->pluck('path')->values()->all();

        return $data;
    }

    public function save(Project $project, array $data): Project
    {
        return DB::transaction(function () use ($project, $data) {
            $tr = $data['tr'] ?? [];
            $photos = array_values($data['photos'] ?? []);
            unset($data['tr'], $data['photos']);

            if (($data['status'] ?? null) === 'published' && ! $project->published_at && empty($data['published_at'])) {
                $data['published_at'] = now();
            }
            $project->fill($data)->save();

            foreach ($tr as $locale => $fields) {
                $fields = array_map(fn ($v) => is_string($v) ? trim($v) : $v, array_intersect_key($fields ?? [], array_flip(self::TR_FIELDS)));
                if (blank($fields['title'] ?? null)) {
                    if ($locale !== Locales::default()) {
                        $project->translations()->where('locale', $locale)->delete(); // falls back to Romanian
                    }

                    continue;
                }
                $fields['slug'] = $this->uniqueSlug($fields['slug'] ?: $fields['title'], $locale, $project->id);
                $project->saveTranslation($locale, $fields);
            }

            $ids = [];
            foreach ($photos as $i => $path) {
                $ids[$this->mediaFor($path)->id] = ['sort' => $i];
            }
            $project->media()->sync($ids);
            $project->forceFill(['cover_media_id' => array_key_first($ids)])->saveQuietly(); // first photo = cover

            return $project->refresh();
        });
    }

    protected function mediaFor(string $path): Media
    {
        if ($m = Media::where('disk', 'media')->where('path', $path)->first()) {
            return $m;
        }
        $disk = Storage::disk('media');
        $abs = $disk->path($path);
        $sha = hash_file('sha256', $abs);
        if ($dupe = Media::where('sha256', $sha)->first()) { // same photo uploaded twice
            $disk->delete($path);

            return $dupe;
        }

        return $this->media->register($path, mime_content_type($abs) ?: 'image/jpeg', $sha, basename($path), dirname($path), ['rights' => 'own']);
    }

    protected function uniqueSlug(string $source, string $locale, int $projectId): string
    {
        $base = Str::slug($source) ?: 'lucrare';
        $slug = $base;
        for ($i = 2; DB::table('project_translations')->where('locale', $locale)->where('slug', $slug)->where('project_id', '!=', $projectId)->exists(); $i++) {
            $slug = $base.'-'.$i;
        }

        return $slug;
    }
}
