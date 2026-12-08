<?php

namespace App\Support;

use App\Models\Lead;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * CRM reports (brief §13): requests received in a period, by stage, county/country, product, marketing source,
 * type, owner and loss reason, with response time, conversion rate and opportunity value.
 * Conversion = requests of the period that reached a signed contract (or later) / all requests of the period (spam excluded).
 */
class CrmReport
{
    public CarbonImmutable $from;

    public CarbonImmutable $to;

    public Collection $leads;

    public function __construct(CarbonImmutable $from, CarbonImmutable $to)
    {
        $tz = 'Europe/Bucharest';
        $this->from = $from->setTimezone($tz)->startOfDay();
        $this->to = $to->setTimezone($tz)->endOfDay();
        $this->leads = Lead::query()->where('status', '!=', 'spam')
            ->whereBetween('created_at', [$this->from->setTimezone($tz)->startOfDay()->utc(), $this->to->setTimezone($tz)->endOfDay()->utc()])
            ->get();
    }

    public static function period(string $key, ?string $from = null, ?string $to = null): array
    {
        $now = CarbonImmutable::now('Europe/Bucharest');

        return match ($key) {
            '7' => [$now->subDays(6), $now],
            '90' => [$now->subDays(89), $now],
            'month' => [$now->startOfMonth(), $now],
            'last_month' => [$now->subMonthNoOverflow()->startOfMonth(), $now->subMonthNoOverflow()->endOfMonth()],
            'year' => [$now->startOfYear(), $now],
            'last_year' => [$now->subYear()->startOfYear(), $now->subYear()->endOfYear()],
            'custom' => [CarbonImmutable::parse($from ?: $now->subDays(29)->toDateString(), 'Europe/Bucharest'),
                CarbonImmutable::parse($to ?: $now->toDateString(), 'Europe/Bucharest')],
            default => [$now->subDays(29), $now],
        };
    }

    public function kpis(): array
    {
        $l = $this->leads;
        $won = $l->whereIn('status', Lead::WON);
        $resp = $l->filter(fn ($x) => $x->first_contacted_at)->map(fn ($x) => $x->created_at->diffInMinutes($x->first_contacted_at) / 60)->sort()->values();

        return [
            'total' => $l->count(),
            'quotes' => $l->whereIn('type', ['quote', 'configurator'])->count(),
            'won' => $won->count(),
            'lost' => $l->where('status', 'lost')->count(),
            'open' => $l->whereIn('status', Lead::OPEN)->count(),
            'conversion' => $l->count() ? round($won->count() / $l->count() * 100, 1) : null,
            'response_median' => $resp->count() ? round($resp->median(), 1) : null,
            'response_avg' => $resp->count() ? round($resp->avg(), 1) : null,
            'responded' => $resp->count(),
            'uncontacted' => $l->where('status', 'new')->count(),
            'pipeline_value' => (float) $l->whereIn('status', Lead::OPEN)->sum('estimated_value'),
            'won_value' => (float) $won->sum('estimated_value'),
        ];
    }

    /**
     * B2B opportunities and execution projects: what is open now (snapshot) and what closed in the period.
     * Values are the team's estimates; "weighted" = value × chance.
     */
    public function b2b(): array
    {
        $range = [$this->from->utc(), $this->to->utc()];
        $open = \App\Models\Opportunity::whereIn('stage', \App\Models\Opportunity::OPEN)->get(['stage', 'value', 'probability']);
        $stages = collect(\App\Models\Opportunity::OPEN)->mapWithKeys(fn ($k) => [$k => [
            'label' => \App\Models\Opportunity::STAGES[$k],
            'count' => $open->where('stage', $k)->count(),
            'value' => (float) $open->where('stage', $k)->sum('value'),
            'weighted' => round($open->where('stage', $k)->sum(fn ($o) => (float) $o->value * ($o->probability ?? 0) / 100), 2),
        ]])->all();
        $closed = \App\Models\Opportunity::whereBetween('closed_at', $range)->get(['stage', 'value']);
        $projects = \App\Models\CrmProject::query()->get(['status', 'value', 'completed_on']);
        $done = $projects->where('status', 'completed')->filter(fn ($p) => $p->completed_on
            && $p->completed_on->betweenIncluded($this->from->startOfDay(), $this->to->endOfDay()));

        return [
            'stages' => $stages,
            'open_count' => $open->count(),
            'open_value' => (float) $open->sum('value'),
            'open_weighted' => round(collect($stages)->sum('weighted'), 2),
            'won' => $closed->where('stage', 'won')->count(),
            'won_value' => (float) $closed->where('stage', 'won')->sum('value'),
            'lost' => $closed->where('stage', 'lost')->count(),
            'projects_active' => $projects->whereIn('status', \App\Models\CrmProject::ACTIVE)->count(),
            'projects_active_value' => (float) $projects->whereIn('status', \App\Models\CrmProject::ACTIVE)->sum('value'),
            'projects_by_status' => collect(\App\Models\CrmProject::STATUSES)->map(fn ($l, $k) => ['label' => $l, 'count' => $projects->where('status', $k)->count()])
                ->filter(fn ($x) => $x['count'] > 0)->all(),
            'projects_done' => $done->count(),
            'projects_done_value' => (float) $done->sum('value'),
        ];
    }

    public function byStage(): array
    {
        $by = $this->leads->countBy('status');

        return collect(Lead::STATUSES)->except('spam')->map(fn ($label, $k) => ['label' => $label, 'count' => $by[$k] ?? 0])->all();
    }

    /** Generic breakdown: label => [count, won, value, share]. */
    protected function group(callable $keyOf, callable $labelOf): array
    {
        $rows = [];
        foreach ($this->leads as $l) {
            $keys = $keyOf($l);
            foreach (is_array($keys) ? ($keys ?: [null]) : [$keys] as $k) {
                $k = $k ?? '—';
                $rows[$k] ??= ['key' => $k, 'label' => $labelOf($k), 'count' => 0, 'won' => 0, 'value' => 0.0];
                $rows[$k]['count']++;
                if (in_array($l->status, Lead::WON, true)) {
                    $rows[$k]['won']++;
                    $rows[$k]['value'] += (float) $l->estimated_value;
                }
            }
        }
        $total = max(1, $this->leads->count());
        foreach ($rows as &$r) {
            $r['share'] = round($r['count'] / $total * 100, 1);
            $r['rate'] = $r['count'] ? round($r['won'] / $r['count'] * 100) : 0;
        }

        return collect($rows)->sortByDesc('count')->values()->all();
    }

    public function byCounty(): array
    {
        return $this->group(
            fn ($l) => ($l->country && $l->country !== 'RO') ? 'country:'.$l->country : ($l->county ? 'county:'.self::normCounty($l->county) : null),
            fn ($k) => match (true) {
                $k === '—' => 'Necunoscut',
                str_starts_with($k, 'country:') => Configurator::countryName(substr($k, 8), 'ro'),
                default => 'jud. '.substr($k, 7),
            });
    }

    public function byProduct(): array
    {
        return $this->group(fn ($l) => self::products($l), fn ($k) => $k === '—' ? 'Nespecificat' : self::productLabel($k));
    }

    public function bySource(): array
    {
        return $this->group(fn ($l) => $l->sourceLabel(), fn ($k) => $k);
    }

    public function byType(): array
    {
        return $this->group(fn ($l) => $l->type, fn ($k) => Lead::TYPES[$k] ?? $k);
    }

    public function byClientType(): array
    {
        return $this->group(fn ($l) => $l->client_type, fn ($k) => $k === '—' ? 'Nespecificat' : trans("configurator.options.client_types.$k", [], 'ro'));
    }

    public function byOwner(): array
    {
        $names = User::pluck('name', 'id');
        $rows = $this->group(fn ($l) => $l->assigned_to, fn ($k) => $k === '—' ? 'Nealocate' : ($names[$k] ?? 'Utilizator șters'));
        // response time per owner
        foreach ($rows as &$r) {
            $set = $this->leads->filter(fn ($l) => ($r['key'] === '—' ? $l->assigned_to === null : (string) $l->assigned_to === (string) $r['key']) && $l->first_contacted_at);
            $r['response'] = $set->count() ? round($set->map(fn ($l) => $l->created_at->diffInMinutes($l->first_contacted_at) / 60)->median(), 1) : null;
        }

        return $rows;
    }

    public function byLostReason(): array
    {
        $lost = $this->leads->where('status', 'lost');
        $total = max(1, $lost->count());

        return $lost->countBy(fn ($l) => $l->lost_reason ?? 'other')->sortDesc()
            ->map(fn ($n, $k) => ['label' => Lead::LOST_REASONS[$k] ?? $k, 'count' => $n, 'share' => round($n / $total * 100, 1)])->values()->all();
    }

    /** Requests per week (or per month for long periods) for the trend chart. */
    public function trend(): array
    {
        $monthly = $this->from->diffInDays($this->to) > 120;
        $buckets = [];
        for ($d = $monthly ? $this->from->startOfMonth() : $this->from->startOfWeek(); $d <= $this->to; $d = $monthly ? $d->addMonth() : $d->addWeek()) {
            $buckets[$d->format($monthly ? 'Y-m' : 'o-W')] = ['label' => $monthly ? $d->locale('ro')->isoFormat('MMM YYYY') : $d->format('d.m'), 'count' => 0, 'won' => 0];
        }
        foreach ($this->leads as $l) {
            $d = $l->created_at->timezone('Europe/Bucharest');
            $k = $d->format($monthly ? 'Y-m' : 'o-W');
            if (isset($buckets[$k])) {
                $buckets[$k]['count']++;
                $buckets[$k]['won'] += in_array($l->status, Lead::WON, true) ? 1 : 0;
            }
        }

        return array_values($buckets);
    }

    /** Product families of a request: chosen in the quote form or derived from configurator elements. */
    public static function products(Lead $l): array
    {
        if ($l->type !== 'configurator') {
            return array_values((array) $l->products);
        }

        return collect($l->items ?? [])->map(fn ($it) => match ($it['kind'] ?? '') {
            'window', 'balcony_door' => ($it['material'] ?? '') === 'alu' ? 'alu_windows' : 'pvc_windows',
            'entrance_door', 'pivot_door' => 'entrance_doors',
            'sliding_door' => 'sliding_doors',
            'folding_door' => 'folding_doors',
            default => 'other',
        })->unique()->values()->all();
    }

    public static function productLabel(string $k): string
    {
        return $k === 'folding_doors' ? trans('configurator.options.kinds.folding_door', [], 'ro') : trans("forms.options.products.$k", [], 'ro');
    }

    protected static function normCounty(string $c): string
    {
        $c = trim(preg_replace('/^(jud(e[tț]ul)?\.?\s*)/iu', '', $c));

        return mb_convert_case(mb_strtolower($c), MB_CASE_TITLE);
    }
}
