<?php

namespace App\Filament\Pages;

use App\Filament\Crm\Crm;
use App\Filament\Resources\CrmProjects\CrmProjectResource;
use App\Filament\Resources\Leads\Actions\LeadActions;
use App\Filament\Resources\LeadTasks\LeadTaskResource;
use App\Models\CrmProject;
use App\Models\LeadTask;
use BackedEnum;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;

/** Calendar of tasks and appointments (brief §13 "Programări"): month view, agenda on phones, installations from projects. */
class Calendar extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCalendar;

    protected static string|\UnitEnum|null $navigationGroup = 'CRM';

    protected static ?int $navigationSort = 3;

    protected static ?string $navigationLabel = 'Calendar programări';

    protected static ?string $title = 'Calendar programări';

    protected static ?string $slug = 'calendar';

    protected string $view = 'filament.pages.calendar';

    protected \Filament\Support\Enums\Width|string|null $maxContentWidth = Width::Full;

    public string $month = '';      // Y-m

    public string $owner = '';      // '' all | 'me' | user id

    public bool $appointments = false;

    public bool $showDone = true;

    public function mount(): void
    {
        $this->month = now(Crm::TZ)->format('Y-m');
        $this->owner = 'me';
    }

    public static function canAccess(): bool
    {
        return auth()->user()?->can('crm.view') ?? false;
    }

    public function first(): CarbonImmutable
    {
        return (preg_match('/^\d{4}-\d{2}$/', $this->month) ? CarbonImmutable::createFromFormat('!Y-m', $this->month, Crm::TZ) : null)
            ?? CarbonImmutable::now(Crm::TZ)->startOfMonth();
    }

    public function shift(int $months): void
    {
        $this->month = $this->first()->addMonthsNoOverflow($months)->format('Y-m');
    }

    public function today(): void
    {
        $this->month = now(Crm::TZ)->format('Y-m');
    }

    /** Weeks (Monday first) of the month grid: each day with its tasks and the installations planned on it. */
    public function getWeeks(): array
    {
        $first = $this->first();
        $start = $first->startOfWeek(CarbonImmutable::MONDAY);
        $end = $first->endOfMonth()->endOfWeek(CarbonImmutable::SUNDAY);

        $owner = fn ($q, string $col = 'assigned_to') => $q
            ->when($this->owner === 'me', fn ($w) => $w->where($col, auth()->id()))
            ->when(ctype_digit($this->owner), fn ($w) => $w->where($col, (int) $this->owner));

        $tasks = $owner(LeadTask::query()->with(['lead', 'contact', 'company', 'opportunity', 'project', 'prospect', 'assignee:id,name'])
            ->whereBetween('due_at', [$start->startOfDay()->utc(), $end->endOfDay()->utc()])
            ->when($this->appointments, fn ($w) => $w->whereIn('type', LeadTask::APPOINTMENTS))
            ->when(! $this->showDone, fn ($w) => $w->whereNull('done_at'))
            ->orderBy('due_at'))->get()
            ->groupBy(fn (LeadTask $t) => $t->due_at->timezone(Crm::TZ)->toDateString());

        $installs = $owner(CrmProject::query()->whereBetween('installation_on', [$start->toDateString(), $end->toDateString()])
            ->whereNotIn('status', ['completed', 'cancelled']))->get()
            ->groupBy(fn (CrmProject $p) => $p->installation_on->toDateString());

        $weeks = [];
        for ($d = $start; $d->lte($end); $d = $d->addDay()) {
            $key = $d->toDateString();
            $weeks[$d->isoWeek().'-'.$d->isoWeekYear()][] = [
                'date' => $d, 'in' => $d->month === $first->month, 'today' => $d->isToday(), 'weekend' => $d->isWeekend(),
                'tasks' => $tasks->get($key, collect()), 'installs' => $installs->get($key, collect()),
            ];
        }

        return array_values($weeks);
    }

    public function canEdit(LeadTask $t): bool
    {
        return auth()->user()->can('update', $t);
    }

    public function toggleDone(int $id): void
    {
        $t = LeadTask::findOrFail($id);
        abort_unless($this->canEdit($t), 403);
        $t->update(['done_at' => $t->done_at ? null : now()]);
        if ($t->done_at) {
            $t->lead?->activities()->create(['user_id' => auth()->id(), 'type' => 'system', 'body' => 'Sarcină făcută: '.$t->title]);
        }
        Notification::make()->title($t->done_at ? 'Marcată ca făcută' : 'Redeschisă')->success()->send();
    }

    public function getOwners(): array
    {
        return LeadActions::team();
    }

    public function taskUrl(LeadTask $t): string
    {
        return $t->about()[1] ?? LeadTaskResource::getUrl();
    }

    public function projectUrl(CrmProject $p): string
    {
        return CrmProjectResource::getUrl('view', ['record' => $p]);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('new')->label('Programare nouă')->icon('heroicon-o-plus')
                ->visible(fn () => auth()->user()->can('create', LeadTask::class))
                ->modalSubmitActionLabel('Salvează')
                ->fillForm(fn () => ['type' => 'measurement', 'assigned_to' => auth()->id(), 'due_at' => now(Crm::TZ)->addDay()->setTime(10, 0)])
                ->schema(LeadActions::taskFields(withLead: true))
                ->action(function (array $data) {
                    $task = LeadTask::create($data + ['created_by' => auth()->id()]);
                    Crm::notifyTask($task);
                    $this->month = $task->due_at->timezone(Crm::TZ)->format('Y-m');
                    Notification::make()->title('Programare salvată')->success()->send();
                }),
            Action::make('list')->label('Vezi ca listă')->icon('heroicon-o-list-bullet')->color('gray')->url(LeadTaskResource::getUrl()),
        ];
    }
}
