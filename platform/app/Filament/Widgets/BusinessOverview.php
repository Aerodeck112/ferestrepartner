<?php

namespace App\Filament\Widgets;

use App\Support\BiReport;
use Filament\Widgets\Concerns\InteractsWithPageFilters;
use Filament\Widgets\Widget;

/** Brief §31: the business at a glance, for the period chosen on the dashboard; each section shows only with its permission. */
class BusinessOverview extends Widget
{
    use InteractsWithPageFilters;

    protected static ?int $sort = 0;

    protected int|string|array $columnSpan = 'full';

    protected string $view = 'filament.widgets.business-overview';

    public static function canView(): bool
    {
        return (bool) self::sections();
    }

    /** Sections the signed-in user may see. */
    public static function sections(): array
    {
        $u = auth()->user();
        if (! $u) {
            return [];
        }

        return array_keys(array_filter([
            'crm' => $u->can('crm.view'),
            'ai' => $u->can('ai.manage') || $u->can('crm.view'),
            'b2b' => $u->can('prospecting.manage') || $u->can('crm.view'),
            'seo' => $u->can('seo.manage'),
            'integrations' => $u->can('settings.manage'),
            'security' => $u->can('security.view'),
        ]));
    }

    protected function getViewData(): array
    {
        $f = $this->pageFilters ?? [];

        return ['r' => BiReport::forPeriod($f['period'] ?? '30', $f['from'] ?? null, $f['to'] ?? null), 'sections' => self::sections()];
    }
}
