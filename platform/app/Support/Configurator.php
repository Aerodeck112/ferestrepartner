<?php

namespace App\Support;

use App\Models\PageTranslation;
use Illuminate\Support\Arr;

/**
 * The joinery configurator: options for the page, server-side validation of the elements, a one-line description per
 * element (e-mails, CRM) and the indicative drawing as SVG (admin, e-mail). The same drawing is made in the browser by
 * resources/js/configurator.js — keep both in step.
 */
class Configurator
{
    protected static ?array $published = null;

    /** Systems whose product page is published (an option without a page would promise something the site does not show). */
    public static function systems(?string $locale = null): array
    {
        $locale ??= app()->getLocale();
        $all = config('configurator.systems');
        self::$published ??= PageTranslation::where('locale', Locales::default())->whereIn('path', array_column($all, 'page'))
            ->whereHas('page', fn ($q) => $q->where('status', 'published'))->with('page.translations')->get()->keyBy('path')->all();
        $out = [];
        foreach ($all as $key => $s) {
            if (! isset(self::$published[$s['page']])) {
                continue;
            }
            $tr = self::$published[$s['page']]->page->translations->firstWhere('locale', $locale) ?? self::$published[$s['page']];
            $out[$key] = $s + ['url' => Locales::url($tr->path, $tr->locale)];
        }

        return $out;
    }

    /** "3 elemente, 5 bucăți în total" with the right plural forms (same CLDR rules as the page script). */
    public static function count(array $items, string $locale): string
    {
        $q = (int) collect($items)->sum('qty');
        $form = function (string $key, int $n) use ($locale) {
            $forms = trans('configurator.'.$key, [], $locale);
            $cat = $n === 1 ? 'one' : ($locale === 'ro' && ($n === 0 || ($n % 100 >= 1 && $n % 100 <= 19)) ? 'few' : 'other');

            return str_replace(':n', (string) $n, $forms[$cat] ?? $forms['other']);
        };

        return trans('configurator.items_count', ['items' => $form('items_n', count($items)), 'pieces' => $form('pieces_n', $q)], $locale);
    }

    public static function flush(): void
    {
        self::$published = null;
    }

    /** Everything the page and its script need, labels in $locale. */
    public static function options(?string $locale = null): array
    {
        $locale ??= app()->getLocale();
        $o = fn (string $g) => trans("configurator.options.$g", [], $locale);
        $cfg = config('configurator');

        return [
            'kinds' => collect($cfg['kinds'])->map(fn ($k, $key) => $k + ['label' => $o('kinds')[$key]])->all(),
            'materials' => Arr::only($o('materials'), $cfg['materials']),
            'systems' => collect(self::systems($locale))->map(fn ($s) => Arr::only($s, ['label', 'material', 'kinds', 'url']))->all(),
            'sliding_types' => collect($cfg['sliding_types'])->map(fn ($t, $key) => $t + ['label' => $o('sliding_types')[$key]])->all(),
            'openings' => $o('openings'),
            'colors' => collect($cfg['colors'])->map(fn ($hex, $key) => ['label' => $o('colors')[$key], 'hex' => $hex])->all(),
            'glazing' => Arr::only($o('glazing'), $cfg['glazing']),
            'glass_features' => Arr::only($o('glass_features'), $cfg['glass_features']),
            'accessories' => Arr::only($o('accessories'), $cfg['accessories']),
            'limits' => $cfg['limits'],
            'max_items' => $cfg['max_items'],
        ];
    }

    public static function countries(?string $locale = null): array
    {
        $locale ??= app()->getLocale();
        $out = [];
        foreach (config('configurator.countries') as $c) {
            $out[$c] = self::countryName($c, $locale);
        }

        return $out;
    }

    public static function countryName(string $code, string $locale): string
    {
        if ($code === 'OTHER') {
            return trans('configurator.options.country_other', [], $locale);
        }

        return class_exists(\Locale::class) ? (\Locale::getDisplayRegion('-'.$code, $locale) ?: $code) : $code;
    }

    /**
     * Validates and cleans the posted elements. Returns [items, errors]; an error names the element and the field.
     * Unknown keys are dropped; options must match the element kind and material.
     */
    public static function normalize(mixed $raw, string $locale): array
    {
        $cfg = config('configurator');
        $systems = self::systems($locale);
        $items = [];
        $errors = [];
        $label = fn (string $k) => trans('configurator.'.$k, [], $locale);
        $fail = function (int $n, string $field) use (&$errors, $locale, $label) {
            $errors[] = trans('configurator.errors.item', ['n' => $n, 'field' => $label($field)], $locale);
        };
        $raw = array_values(array_filter(is_array($raw) ? $raw : [], 'is_array'));
        if (! $raw) {
            return [[], [trans('configurator.errors.items', [], $locale)]];
        }
        foreach (array_slice($raw, 0, $cfg['max_items']) as $i => $r) {
            $n = $i + 1;
            $kind = (string) ($r['kind'] ?? '');
            $k = $cfg['kinds'][$kind] ?? null;
            if (! $k) {
                $fail($n, 'kind');

                continue;
            }
            $material = in_array($r['material'] ?? null, $k['materials'], true) ? $r['material'] : null;
            if (! $material) {
                $fail($n, 'material');
            }
            $system = (string) ($r['system'] ?? 'unsure');
            if ($system !== 'unsure' && (! isset($systems[$system]) || $systems[$system]['material'] !== $material || ! in_array($kind, $systems[$system]['kinds'], true))) {
                $system = 'unsure';
            }
            $num = fn ($v) => is_numeric($v) ? (int) $v : null;
            [$wMin, $wMax] = $cfg['limits']['width'];
            [$hMin, $hMax] = $cfg['limits']['height'];
            [$qMin, $qMax] = $cfg['limits']['qty'];
            $width = $num($r['width'] ?? null);
            $height = $num($r['height'] ?? null);
            $qty = $num($r['qty'] ?? 1) ?? 1;
            if ($width === null || $width < $wMin || $width > $wMax) {
                $fail($n, 'width');
            }
            if ($height === null || $height < $hMin || $height > $hMax) {
                $fail($n, 'height');
            }
            if ($qty < $qMin || $qty > $qMax) {
                $fail($n, 'qty');
            }
            [$sMin, $sMax] = $k['sashes'];
            $count = min(max($num($r['sash_count'] ?? null) ?? $k['default_sashes'], $sMin), $sMax);
            $sashes = [];
            for ($s = 0; $s < $count; $s++) {
                $op = $r['sashes'][$s] ?? null;
                $sashes[] = in_array($op, $k['openings'], true) ? $op : $k['openings'][min(1, count($k['openings']) - 1)];
            }
            $sliding = null;
            if ($kind === 'sliding_door') {
                $st = $r['sliding_type'] ?? null;
                $sliding = isset($cfg['sliding_types'][$st]) && in_array($material, $cfg['sliding_types'][$st]['materials'], true) ? $st : null;
            }
            $color = fn ($v) => array_key_exists((string) $v, $cfg['colors']) ? (string) $v : 'unsure';
            $pick = fn ($list, $vals) => array_values(array_intersect($list, (array) $vals));
            $items[] = array_filter([
                'kind' => $kind, 'material' => $material, 'system' => $system, 'sliding_type' => $sliding,
                'qty' => $qty, 'width' => $width, 'height' => $height, 'sashes' => $sashes,
                'color_in' => $color($r['color_in'] ?? 'white'), 'color_out' => $color($r['color_out'] ?? 'white'),
                'glazing' => in_array($r['glazing'] ?? null, $cfg['glazing'], true) ? $r['glazing'] : 'unsure',
                'glass' => $pick($cfg['glass_features'], $r['glass'] ?? []),
                'accessories' => $pick($cfg['accessories'], $r['accessories'] ?? []),
                'notes' => mb_substr(trim(strip_tags((string) ($r['notes'] ?? ''))), 0, 500),
            ], fn ($v) => $v !== null && $v !== '' && $v !== []);
        }

        return [$items, array_values(array_unique($errors))];
    }

    /** "2 × Fereastră, PVC, Salamander bluEvolution 82 — 1200 × 1400 mm; canate: …" */
    public static function describe(array $it, string $locale): string
    {
        $o = fn (string $g, ?string $k) => $k === null ? null : trans("configurator.options.$g.$k", [], $locale);
        $l = fn (string $k) => trans('configurator.'.$k, [], $locale);
        $system = ($it['system'] ?? 'unsure') === 'unsure' ? $l('system_unsure') : (config('configurator.systems.'.$it['system'].'.label') ?? $it['system']);
        $parts = [
            ($it['qty'] ?? 1).' × '.$o('kinds', $it['kind']).', '.$o('materials', $it['material'] ?? null).', '.$system
                .' — '.($it['width'] ?? '?').' × '.($it['height'] ?? '?').' '.$l('mm'),
        ];
        if (! empty($it['sliding_type'])) {
            $parts[] = $o('sliding_types', $it['sliding_type']);
        }
        $parts[] = $l(in_array($it['kind'], ['sliding_door', 'folding_door'], true) ? 'panels' : 'sashes').': '
            .collect($it['sashes'] ?? [])->map(fn ($s) => $o('openings', $s))->implode(' | ');
        $parts[] = $l('color_in').': '.$o('colors', $it['color_in'] ?? 'unsure').'; '.$l('color_out').': '.$o('colors', $it['color_out'] ?? 'unsure');
        $parts[] = $l('glazing').': '.collect([$o('glazing', $it['glazing'] ?? 'unsure')])->merge(collect($it['glass'] ?? [])->map(fn ($g) => $o('glass_features', $g)))->implode(', ');
        if (! empty($it['accessories'])) {
            $parts[] = $l('accessories').': '.collect($it['accessories'])->map(fn ($a) => $o('accessories', $a))->implode(', ');
        }
        if (! empty($it['notes'])) {
            $parts[] = $l('item_notes').': '.$it['notes'];
        }

        return implode('; ', $parts);
    }

    // ------------------------------------------------------------------ drawing

    /** Indicative elevation seen from inside (DIN 1356 symbols: the triangle points to the hinge side). */
    public static function sketch(array $it, int $size = 220): string
    {
        $W0 = max((int) ($it['width'] ?? 1000), 1);
        $H0 = max((int) ($it['height'] ?? 1000), 1);
        $k = 200 / max($W0, $H0);
        $W = round($W0 * $k, 1);
        $H = round($H0 * $k, 1);
        $pad = 22;
        $colors = config('configurator.colors');
        $cin = $colors[$it['color_in'] ?? 'white'] ?? '#d9dddf';
        $cout = $colors[$it['color_out'] ?? 'white'] ?? '#d9dddf';
        $line = in_array($it['color_in'] ?? 'white', ['white', 'other', 'unsure'], true) ? '#5d666b' : '#1f2224';
        $f = 6; // frame
        $sashes = $it['sashes'] ?? ['fixed'];
        $n = max(count($sashes), 1);
        $sw = ($W - 2 * $f) / $n;
        $door = $it['kind'] !== 'window';
        $x0 = $pad;
        $y0 = 6;
        $svg = sprintf('<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 %s %s" width="%d" role="img" aria-hidden="true" font-family="sans-serif">',
            $W + $pad + 6, $H + $pad + 6, $size);
        $svg .= sprintf('<rect x="%s" y="%s" width="%s" height="%s" fill="%s" stroke="%s" stroke-width="2"/>', $x0 - 1, $y0 - 1, $W + 2, $H + 2, $cin, $cout);
        foreach ($sashes as $i => $op) {
            $sx = $x0 + $f + $i * $sw;
            $sy = $y0 + $f;
            $sh = $H - 2 * $f;
            $inset = $op === 'fixed' ? 1 : 4;
            $gx = $sx + $inset;
            $gy = $sy + $inset;
            $gw = $sw - 2 * $inset;
            $gh = $sh - 2 * $inset;
            $panel = $it['kind'] === 'entrance_door' && $op !== 'fixed';
            $svg .= sprintf('<rect x="%s" y="%s" width="%s" height="%s" fill="%s" stroke="%s" stroke-width="0.8"/>', $sx, $sy, $sw, $sh, $cin, $line);
            $svg .= sprintf('<rect x="%s" y="%s" width="%s" height="%s" fill="%s" stroke="%s" stroke-width="0.6"/>', $gx, $gy, $gw, $gh, $panel ? $cin : '#dbe7ea', $line);
            $svg .= self::symbol($op, $gx, $gy, $gw, $gh, $line, $door, $H0, $i);
        }
        // dimension lines
        $svg .= sprintf('<text x="%s" y="%s" font-size="9" text-anchor="middle" fill="#5d666b">%d</text>', $x0 + $W / 2, $y0 + $H + 16, $W0);
        $svg .= sprintf('<text x="%s" y="%s" font-size="9" text-anchor="middle" fill="#5d666b" transform="rotate(-90 %s %s)">%d</text>', $x0 - 9, $y0 + $H / 2, $x0 - 9, $y0 + $H / 2, $H0);

        return $svg.'</svg>';
    }

    protected static function symbol(string $op, float $x, float $y, float $w, float $h, string $c, bool $door, int $H0, int $i): string
    {
        $p = fn (array $pts, bool $dash = false) => '<polyline points="'.implode(' ', array_map(fn ($q) => round($q[0], 1).','.round($q[1], 1), $pts)).'" fill="none" stroke="'.$c.'" stroke-width="0.8"'.($dash ? ' stroke-dasharray="3 2"' : '').'/>';
        $handleY = $door ? $y + $h - min(max(1050 / max($H0, 1) * $h, 8), $h - 8) : $y + $h / 2;
        $handle = fn (float $hx) => sprintf('<rect x="%s" y="%s" width="2.4" height="10" rx="1" fill="%s"/>', round($hx - 1.2, 1), round($handleY - 5, 1), $c);
        // the lines meet on the handle side (opening side): hinges left → apex on the right; tilt → apex at the top
        $turnL = [[$x, $y], [$x + $w, $y + $h / 2], [$x, $y + $h]];
        $turnR = [[$x + $w, $y], [$x, $y + $h / 2], [$x + $w, $y + $h]];
        $tilt = [[$x, $y + $h], [$x + $w / 2, $y], [$x + $w, $y + $h]];
        $arrow = function (int $dir) use ($x, $y, $w, $h, $c) {
            $cy = $y + $h / 2;
            $a = $x + $w * 0.2;
            $b = $x + $w * 0.8;
            [$from, $to] = $dir < 0 ? [$b, $a] : [$a, $b];

            return sprintf('<line x1="%s" y1="%s" x2="%s" y2="%s" stroke="%s" stroke-width="1.2"/><polyline points="%s,%s %s,%s %s,%s" fill="none" stroke="%s" stroke-width="1.2"/>',
                round($from, 1), round($cy, 1), round($to, 1), round($cy, 1), $c,
                round($to - 6 * $dir, 1), round($cy - 5, 1), round($to, 1), round($cy, 1), round($to - 6 * $dir, 1), round($cy + 5, 1), $c);
        };

        return match ($op) {
            'turn_left' => $p($turnL).$handle($x + $w - 4),
            'turn_right' => $p($turnR).$handle($x + 4),
            'tilt_turn_left' => $p($turnL).$p($tilt, true).$handle($x + $w - 4),
            'tilt_turn_right' => $p($turnR).$p($tilt, true).$handle($x + 4),
            'tilt' => $p($tilt).sprintf('<rect x="%s" y="%s" width="10" height="2.4" rx="1" fill="%s"/>', round($x + $w / 2 - 5, 1), round($y + 3, 1), $c),
            'slide_left' => $arrow(-1),
            'slide_right' => $arrow(1),
            'fold' => $p($i % 2 ? $turnR : $turnL),
            'pivot' => sprintf('<line x1="%s" y1="%s" x2="%s" y2="%s" stroke="%s" stroke-width="0.8" stroke-dasharray="4 2 1 2"/>', round($x + $w / 3, 1), $y, round($x + $w / 3, 1), $y + $h, $c)
                .$p([[$x + $w / 3, $y], [$x + $w, $y + $h / 2], [$x + $w / 3, $y + $h]]).$handle($x + $w - 4),
            default => sprintf('<text x="%s" y="%s" font-size="%s" text-anchor="middle" fill="%s">F</text>', round($x + $w / 2, 1), round($y + $h / 2 + 3, 1), 9, $c),
        };
    }
}
