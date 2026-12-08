<?php

namespace App\Support;

use App\Models\Media;
use App\Models\Project;
use App\Models\Setting;
use Illuminate\Support\Collection;

/**
 * Home page slider: real project photos only (no stock, no invented claims).
 *  - Admin › Conținut › Prima pagină chooses the photos and their order (Setting home.slides = [{media_id, project_id}]).
 *  - Nothing chosen → automatic: the hero photo first, then the cover of each reviewed project with a landscape photo.
 * Each slide: media, and (when linked to a published project) its title, category and URL for the caption.
 */
class HomeSlides
{
    public const MAX = 6;

    public const DEFAULT_INTERVAL = 7;

    /** @return Collection<int, array{media: Media, title: ?string, category: ?string, url: ?string}> */
    public static function get(?string $locale = null): Collection
    {
        $locale ??= app()->getLocale();
        $chosen = collect(Setting::get('home', 'slides', []))->filter(fn ($s) => filled($s['media_id'] ?? null))->take(self::MAX);
        $rows = $chosen->isNotEmpty() ? $chosen->values()->all() : self::automatic();

        $media = Media::whereIn('id', array_column($rows, 'media_id'))->get()->keyBy('id');
        $projects = Project::published()->with(['translations', 'category.translations'])
            ->whereIn('id', array_filter(array_column($rows, 'project_id')))->get()->keyBy('id');

        return collect($rows)->map(function ($r) use ($media, $projects, $locale) {
            $m = $media->get((int) $r['media_id']);
            if (! $m) {
                return null;
            }
            $p = $projects->get((int) ($r['project_id'] ?? 0));

            return [
                'media' => $m,
                'title' => $p?->t('title', $locale) ?: ($m->captionText($locale) ?: null),
                'category' => $p?->category?->name($locale),
                'url' => $p?->url($locale),
            ];
        })->filter()->values();
    }

    public static function interval(): int
    {
        return min(max((int) Setting::get('home', 'slide_interval', self::DEFAULT_INTERVAL), 4), 15);
    }

    /** Default selection while the client has not chosen: only finished (reviewed) projects with a wide photo. */
    public static function automatic(): array
    {
        $rows = [];
        $heroId = Setting::get('home', 'hero_media_id') ?: Media::where('legacy_url', 'like', '%/002-img-1.jpg')->value('id');
        $projects = Project::published()->with(['cover', 'media'])->where('needs_review', false)
            ->orderByDesc('is_featured')->orderBy('sort')->get();
        if ($heroId) {
            $owner = $projects->first(fn (Project $p) => $p->cover_media_id === (int) $heroId || $p->media->contains('id', (int) $heroId));
            $rows[] = ['media_id' => (int) $heroId, 'project_id' => $owner?->id];
        }
        foreach ($projects as $p) {
            $m = $p->coverImage();
            if (! $m || ! $m->width || $m->width / max($m->height, 1) < 1.4 || collect($rows)->contains('project_id', $p->id)) {
                continue;
            }
            $rows[] = ['media_id' => $m->id, 'project_id' => $p->id];
            if (count($rows) >= self::MAX) {
                break;
            }
        }

        return $rows;
    }
}
