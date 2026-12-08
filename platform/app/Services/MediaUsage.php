<?php

namespace App\Services;

use App\Models\Media;
use App\Models\Setting;
use Illuminate\Support\Facades\DB;

/** Where a file is used (pages, portfolio, menu, settings) — shown in the library and checked before deletion. */
class MediaUsage
{
    /** @return list<array{type: string, label: string, url: ?string}> */
    public static function of(Media $m): array
    {
        $id = (int) $m->id;
        $out = [];
        $pages = DB::table('page_translations as t')->join('pages as p', 'p.id', '=', 't.page_id')
            ->where(fn ($q) => $q->where('t.blocks', 'like', '%"media_id":'.$id.',%')->orWhere('t.blocks', 'like', '%"media_id":'.$id.'}%')
                ->orWhere('t.og_media_id', $id)->orWhere('p.hero_media_id', $id))
            ->whereNull('p.deleted_at')->select('p.id', DB::raw("(select title from page_translations x where x.page_id = p.id and x.locale = 'ro' limit 1) as title"))->distinct()->get();
        foreach ($pages as $p) {
            $out[] = ['type' => 'Pagină', 'label' => $p->title, 'url' => route('filament.admin.resources.pagini.edit', $p->id)];
        }
        $projects = DB::table('projects as p')->leftJoin('project_media as pm', 'pm.project_id', '=', 'p.id')
            ->where(fn ($q) => $q->where('pm.media_id', $id)->orWhere('p.cover_media_id', $id))->whereNull('p.deleted_at')
            ->distinct()->pluck('p.id');
        foreach ($projects as $pid) {
            $title = DB::table('project_translations')->where('project_id', $pid)->where('locale', 'ro')->value('title');
            $out[] = ['type' => 'Lucrare', 'label' => (string) $title, 'url' => route('filament.admin.resources.projects.edit', $pid)];
        }
        foreach (DB::table('categories')->where('image_media_id', $id)->pluck('id') as $cid) {
            $out[] = ['type' => 'Meniu', 'label' => 'element #'.$cid, 'url' => route('filament.admin.resources.meniu.edit', $cid)];
        }
        $inSlider = collect(Setting::get('home', 'slides', []))->contains(fn ($s) => (int) ($s['media_id'] ?? 0) === $id)
            || (int) Setting::get('home', 'hero_media_id') === $id;
        if ($inSlider) {
            $out[] = ['type' => 'Prima pagină', 'label' => 'Slider', 'url' => route('filament.admin.pages.prima-pagina')];
        }

        return $out;
    }

    public static function count(Media $m): int
    {
        return count(self::of($m));
    }
}
