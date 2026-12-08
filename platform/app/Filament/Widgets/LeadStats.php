<?php

namespace App\Filament\Widgets;

use App\Models\Lead;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class LeadStats extends StatsOverviewWidget
{
    protected static ?int $sort = 1;

    public static function canView(): bool
    {
        return auth()->user()?->can('crm.view') ?? false;
    }

    protected function getStats(): array
    {
        $now = now();
        $last = Lead::where('status', '!=', 'spam')->where('created_at', '>=', $now->copy()->subDays(30));
        $prev = Lead::where('status', '!=', 'spam')->whereBetween('created_at', [$now->copy()->subDays(60), $now->copy()->subDays(30)])->count();
        $n30 = (clone $last)->count();
        $quotes30 = (clone $last)->whereIn('type', ['quote', 'configurator'])->count();
        $new = Lead::where('status', 'new')->count();
        $open = Lead::whereIn('status', Lead::OPEN);
        $pipeline = (float) (clone $open)->sum('estimated_value');
        $daily = collect(range(13, 0))->map(fn ($d) => Lead::where('status', '!=', 'spam')->whereDate('created_at', $now->copy()->subDays($d)->toDateString())->count())->all();
        $url = route('filament.admin.resources.leads.index');

        return [
            Stat::make('Solicitări noi', $new)->description($new ? 'de contactat' : 'toate au fost preluate')
                ->color($new ? 'danger' : 'success')->url($url.'?filters[status][values][0]=new'),
            Stat::make('Ultimele 30 de zile', $n30)
                ->description($prev ? (($n30 >= $prev ? '+' : '').($n30 - $prev).' față de cele 30 de zile anterioare') : 'solicitări (fără spam)')
                ->chart($daily)->color('primary'),
            Stat::make('Cereri de ofertă (30 de zile)', $quotes30)->description(($n30 - $quotes30).(($n30 - $quotes30) === 1 ? ' mesaj' : ' mesaje').' de contact'),
            Stat::make('În lucru', (clone $open)->count())
                ->description($pipeline ? 'valoare estimată '.number_format($pipeline, 0, ',', '.').' lei' : 'valoarea se completează pe fiecare solicitare')
                ->url(route('filament.admin.pages.kanban'))->color('info'),
        ];
    }
}
