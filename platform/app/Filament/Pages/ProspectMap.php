<?php

namespace App\Filament\Pages;

use App\Filament\Resources\Prospects\ProspectResource;
use App\Models\Prospect;
use App\Support\Configurator;
use App\Support\Prospecting;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;

/**
 * Interactive map of prospects (brief §15 "Hartă interactivă"), grouped by county (abroad: by country).
 * Points are our own county-seat coordinates, never Google's: the Places terms do not allow Google content on other maps.
 */
class ProspectMap extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedMap;

    protected static string|\UnitEnum|null $navigationGroup = 'Prospectare B2B';

    protected static ?int $navigationSort = 4;

    protected static ?string $navigationLabel = 'Hartă';

    protected static ?string $title = 'Harta firmelor potențiale';

    protected static ?string $slug = 'prospectare/harta';

    protected string $view = 'filament.pages.prospect-map';

    protected \Filament\Support\Enums\Width|string|null $maxContentWidth = Width::Full;

    public string $category = '';

    public string $status = 'open';

    public int $minScore = 0;

    public static function canAccess(): bool
    {
        return auth()->user()?->can('prospecting.manage') ?? false;
    }

    public function updated(): void
    {
        $this->dispatch('prospect-map', points: $this->points());
    }

    /** @return array<int, array{label: string, lat: float, lng: float, count: int, high: int, avg: int, url: string}> */
    public function points(): array
    {
        $rows = Prospect::query()
            ->when($this->category !== '', fn ($q) => $q->where('category', $this->category))
            ->when($this->status === 'open', fn ($q) => $q->whereIn('status', ['new', 'qualified']))
            ->when(in_array($this->status, array_keys(Prospecting::STATUSES), true), fn ($q) => $q->where('status', $this->status))
            ->when($this->minScore > 0, fn ($q) => $q->where('score', '>=', $this->minScore))
            ->get(['country', 'county', 'score', 'relevance']);
        $counties = Prospecting::counties();
        $out = [];
        foreach ($rows->groupBy(fn ($p) => $p->country === 'RO' ? 'RO:'.$p->county : $p->country) as $key => $group) {
            [$lat, $lng, $label, $filter] = str_starts_with($key, 'RO:')
                ? [($c = $counties[substr($key, 3)] ?? null)['lat'] ?? null, $c['lng'] ?? null, 'jud. '.substr($key, 3), ['county' => ['values' => [substr($key, 3)]]]]
                : [Prospecting::COUNTRY_POINTS[$key][0] ?? null, Prospecting::COUNTRY_POINTS[$key][1] ?? null, Configurator::countryName($key, 'ro'), ['country' => ['values' => [$key]]]];
            if ($lat === null) {
                continue;
            }
            $out[] = ['label' => $label, 'lat' => (float) $lat, 'lng' => (float) $lng, 'count' => $group->count(),
                'high' => $group->where('relevance', 'high')->count(), 'avg' => (int) round($group->avg('score')),
                'url' => ProspectResource::getUrl('index', ['filters' => $filter + ['status' => ['values' => $this->statusValues()]]
                    + ($this->category !== '' ? ['category' => ['values' => [$this->category]]] : [])])];
        }

        return $out;
    }

    /** Firms that cannot be placed: Romanian ones without a known county, or abroad outside the mapped countries. */
    public function unplaced(): int
    {
        $total = Prospect::query()
            ->when($this->category !== '', fn ($q) => $q->where('category', $this->category))
            ->when($this->status === 'open', fn ($q) => $q->whereIn('status', ['new', 'qualified']))
            ->when(in_array($this->status, array_keys(Prospecting::STATUSES), true), fn ($q) => $q->where('status', $this->status))
            ->when($this->minScore > 0, fn ($q) => $q->where('score', '>=', $this->minScore))->count();

        return $total - array_sum(array_column($this->points(), 'count'));
    }

    protected function statusValues(): array
    {
        return match ($this->status) {
            'open' => ['new', 'qualified'], '' => [], default => [$this->status]
        };
    }
}
