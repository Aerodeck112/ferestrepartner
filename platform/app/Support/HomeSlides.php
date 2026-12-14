<?php

namespace App\Support;

use App\Models\Media;
use App\Models\Page;
use App\Models\Project;
use App\Models\Setting;
use Illuminate\Support\Collection;

/**
 * Home page slider — the layout of the slider on the WordPress site (full-width photo, large title, one white button,
 * vertical progress rail with the slide number, social links and "scroll down").
 *  - Admin › Conținut › Prima pagină chooses photo, title, button text and the page the button opens, per slide
 *    (Setting home.slides = [{media_id, heading: {ro, en, …}, button: {ro, …}, page_id, project_id}]).
 *  - fp:import-legacy writes the two slides of the old site there (same photos, same words) when nothing is chosen.
 *  - Nothing chosen at all → automatic: reviewed project photos, titled with the project name.
 * A text missing in a language falls back to Romanian, as the old site showed it in every language.
 */
class HomeSlides
{
    public const MAX = 6;

    /** Slider Revolution's default slide length on the old site (9 s) */
    public const DEFAULT_INTERVAL = 9;

    /** @return Collection<int, array{media: Media, heading: string, button: string, url: ?string, title: ?string, category: ?string}> */
    public static function get(?string $locale = null): Collection
    {
        $locale ??= app()->getLocale();
        $chosen = collect(Setting::get('home', 'slides', []))->filter(fn ($s) => filled($s['media_id'] ?? null))->take(self::MAX);
        $rows = $chosen->isNotEmpty() ? $chosen->values()->all() : self::automatic();

        $media = Media::whereIn('id', array_column($rows, 'media_id'))->get()->keyBy('id');
        $projects = Project::published()->with(['translations', 'category.translations'])
            ->whereIn('id', array_filter(array_column($rows, 'project_id')))->get()->keyBy('id');
        $pages = Page::published()->with('translations')
            ->whereIn('id', array_filter(array_column($rows, 'page_id')))->get()->keyBy('id');
        $quote = null;

        return collect($rows)->map(function ($r) use ($media, $projects, $pages, $locale, &$quote) {
            $m = $media->get((int) $r['media_id']);
            if (! $m) {
                return null;
            }
            $p = $projects->get((int) ($r['project_id'] ?? 0));
            $page = $pages->get((int) ($r['page_id'] ?? 0));
            $text = fn (string $key) => trim((string) (($r[$key][$locale] ?? null) ?: ($r[$key][Locales::default()] ?? '')));

            $url = $page?->publicUrl($locale) ?? $p?->url($locale);
            $button = $text('button');
            if ($page && ($tr = $page->translations->firstWhere('locale', $locale)) && $tr->isPublic() && blank($r['button'][$locale] ?? null)) {
                $button = $tr->title; // the linked page's own name in this language
            }
            if (! $url) {
                $url = ($quote ??= Page::published()->where('template', 'quote')->first()?->publicUrl($locale));
                $button = $button ?: __('site.request_quote_short');
            }

            return [
                'media' => $m,
                'heading' => $text('heading') ?: ($p?->t('title', $locale) ?: __('site.hero_title')),
                'button' => $button ?: ($p ? __('site.see_project') : __('site.request_quote_short')),
                'url' => $url,
                'title' => $p?->t('title', $locale) ?: ($m->captionText($locale) ?: null),
                'category' => $p?->category?->name($locale),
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
