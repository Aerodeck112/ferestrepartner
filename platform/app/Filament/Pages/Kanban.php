<?php

namespace App\Filament\Pages;

use App\Filament\Resources\Leads\Actions\LeadActions;
use App\Models\Lead;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Collection;

/** Pipeline board (brief §13 "Kanban"): one column per stage, drag a card (or pick a stage) to move it. */
class Kanban extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedViewColumns;

    protected static string|\UnitEnum|null $navigationGroup = 'CRM';

    protected static ?int $navigationSort = 1;

    protected static ?string $navigationLabel = 'Pipeline (Kanban)';

    protected static ?string $title = 'Pipeline comercial';

    protected static ?string $slug = 'kanban';

    protected string $view = 'filament.pages.kanban';

    protected \Filament\Support\Enums\Width|string|null $maxContentWidth = \Filament\Support\Enums\Width::Full;

    /** Columns shown; delivered / lost show only the last 60 days. */
    public const COLUMNS = ['new', 'contacted', 'qualifying', 'measurement', 'offer_prep', 'offer_sent', 'negotiation',
        'contract', 'production', 'installation', 'completed', 'lost'];

    protected const RECENT_ONLY = ['completed', 'lost'];

    protected const PER_COLUMN = 60;

    public string $search = '';

    public string $owner = '';   // '' all | 'me' | 'none' | user id

    public string $type = '';

    public string $priority = '';

    public static function canAccess(): bool
    {
        return auth()->user()?->can('crm.view') ?? false;
    }

    public function canMove(): bool
    {
        return auth()->user()?->can('crm.manage') ?? false;
    }

    public function getBoard(): array
    {
        $q = Lead::query()->whereIn('status', self::COLUMNS)->with('assignee:id,name')
            ->where(fn ($w) => $w->whereNotIn('status', self::RECENT_ONLY)->orWhere('stage_changed_at', '>=', now()->subDays(60)))
            ->when($this->search !== '', fn ($w) => $w->where(fn ($s) => $s->where('name', 'like', "%{$this->search}%")
                ->orWhere('reference', 'like', "%{$this->search}%")->orWhere('company', 'like', "%{$this->search}%")
                ->orWhere('city', 'like', "%{$this->search}%")->orWhere('phone', 'like', "%{$this->search}%")))
            ->when($this->owner === 'me', fn ($w) => $w->where('assigned_to', auth()->id()))
            ->when($this->owner === 'none', fn ($w) => $w->whereNull('assigned_to'))
            ->when(ctype_digit($this->owner), fn ($w) => $w->where('assigned_to', (int) $this->owner))
            ->when($this->type !== '', fn ($w) => $w->where('type', $this->type))
            ->when($this->priority !== '', fn ($w) => $w->where('priority', $this->priority))
            ->orderByRaw("FIELD(priority, 'urgent', 'high', 'normal', 'low')")
            ->orderBy('board_order')->orderByDesc('score')->orderBy('created_at');

        /** @var Collection $all */
        $all = $q->get(['id', 'reference', 'name', 'company', 'city', 'type', 'status', 'priority', 'score', 'estimated_value',
            'assigned_to', 'tags', 'created_at', 'stage_changed_at', 'items', 'openings', 'phone']);
        $by = $all->groupBy('status');
        $cols = [];
        foreach (self::COLUMNS as $s) {
            $leads = $by->get($s, collect());
            $cols[$s] = [
                'label' => Lead::STATUSES[$s],
                'count' => $leads->count(),
                'value' => (float) $leads->sum('estimated_value'),
                'leads' => $leads->take(self::PER_COLUMN),
                'more' => max(0, $leads->count() - self::PER_COLUMN),
                'recent' => in_array($s, self::RECENT_ONLY, true),
            ];
        }

        return $cols;
    }

    /** Called by the board: a card dropped in $stage, $order = card ids of that column top to bottom. */
    public function move(int $id, string $stage, array $order = []): void
    {
        abort_unless($this->canMove() && in_array($stage, self::COLUMNS, true), 403);
        $lead = Lead::findOrFail($id);
        if ($stage === 'lost' && $lead->status !== 'lost') {
            $this->mountAction('lose', ['lead' => $id]);

            return;
        }
        if ($lead->status !== $stage) {
            $lead->setStatus($stage, auth()->user());
            Notification::make()->title($lead->name.' → '.Lead::STATUSES[$stage])->success()->send();
        }
        foreach (array_values(array_filter($order, 'is_numeric')) as $i => $leadId) {
            Lead::whereKey((int) $leadId)->where('status', $stage)->update(['board_order' => $i + 1]);
        }
    }

    public function loseAction(): Action
    {
        return Action::make('lose')->modalHeading('Solicitare pierdută')->modalSubmitActionLabel('Marchează pierdută')
            ->modalDescription(fn (array $arguments) => ($l = Lead::find($arguments['lead'] ?? 0)) ? $l->reference.' · '.$l->name : null)
            ->schema([
                Select::make('lost_reason')->label('Motivul')->options(Lead::LOST_REASONS)->required()->native(false),
                Textarea::make('note')->label('Notă (opțional)')->rows(3),
            ])
            ->action(function (array $data, array $arguments) {
                abort_unless($this->canMove(), 403);
                $lead = Lead::findOrFail($arguments['lead']);
                $lead->setStatus('lost', auth()->user(), $data['note'] ?? null, $data['lost_reason']);
                Notification::make()->title($lead->name.' → Pierdut')->success()->send();
            });
    }

    public function getOwners(): array
    {
        return LeadActions::team();
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('list')->label('Vezi ca listă')->icon('heroicon-o-list-bullet')->color('gray')
                ->url(route('filament.admin.resources.leads.index')),
        ];
    }
}
