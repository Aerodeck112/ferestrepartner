<?php

namespace App\Console\Commands;

use App\Mail\CrmAlerts as CrmAlertsMail;
use App\Models\Lead;
use App\Models\LeadTask;
use App\Models\Setting;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Mail;

/**
 * Reminders and alerts (brief §13), run every 10 minutes by the scheduler:
 *  - tasks / appointments: reminder 15 minutes before the due time, to the person it is assigned to;
 *  - requests still "new" after `leads.alert_new_hours` (default 4) — during working hours only;
 *  - offers sent with no stage change and no contact for `leads.alert_offer_days` (default 7).
 * Lead alerts repeat at most once a day per request. Each person gets one panel notification per item and one e-mail per run.
 */
class CrmAlerts extends Command
{
    protected $signature = 'fp:crm-alerts {--dry-run : list what would be sent}';

    protected $description = 'Task reminders and alerts for uncontacted requests and unanswered offers';

    protected const TZ = 'Europe/Bucharest';

    protected ?Collection $managers = null;

    public function handle(): int
    {
        $out = []; // user id => ['tasks' => [], 'uncontacted' => [], 'offers' => []]
        $push = function (iterable $users, string $group, array $row, string $title, string $body, string $icon, string $color) use (&$out) {
            foreach ($users as $u) {
                $out[$u->id]['user'] = $u;
                $out[$u->id][$group][] = $row;
                if (! $this->option('dry-run')) {
                    Notification::make()->title($title)->body($body)->icon($icon)->iconColor($color)
                        ->actions([Action::make('open')->label('Deschide')->url($row['url'])->markAsRead()])
                        ->sendToDatabase($u);
                }
            }
        };

        // 1. task reminders
        $tasks = LeadTask::open()->whereNull('reminded_at')->where('due_at', '<=', now()->addMinutes(15))->with(['assignee', 'lead'])->get();
        foreach ($tasks as $t) {
            $users = $t->assignee && $t->assignee->is_active ? collect([$t->assignee]) : $this->managers();
            $when = $t->due_at->timezone(self::TZ)->format('d.m.Y H:i');
            $row = ['title' => $t->title, 'url' => $t->lead ? route('filament.admin.resources.leads.view', $t->lead) : \App\Filament\Resources\LeadTasks\LeadTaskResource::getUrl('index'),
                'meta' => collect([LeadTask::TYPES[$t->type] ?? $t->type, $when, $t->location, $t->lead?->reference])->filter()->implode(' · ')];
            $push($users, 'tasks', $row, ($t->due_at->isPast() ? 'Sarcină la termen: ' : 'În curând: ').$t->title, $row['meta'], 'heroicon-o-bell-alert', 'warning');
            if (! $this->option('dry-run')) {
                $t->forceFill(['reminded_at' => now()])->saveQuietly();
            }
        }

        // 2-3. lead alerts, working hours only (no 3 a.m. e-mails about a form sent at midnight)
        $hour = (int) now(self::TZ)->format('G');
        if ($hour >= 8 && $hour < 20) {
            $hours = max(1, (int) Setting::get('leads', 'alert_new_hours', 4));
            $days = max(1, (int) Setting::get('leads', 'alert_offer_days', 7));
            $due = fn ($q) => $q->where(fn ($w) => $w->whereNull('alerted_at')->orWhere('alerted_at', '<', now()->subDay()));

            $new = $due(Lead::where('status', 'new')->where('created_at', '<', now()->subHours($hours)))->with('assignee')->get();
            foreach ($new as $l) {
                $age = $l->created_at->locale('ro')->diffForHumans(['parts' => 1]);
                $row = ['title' => $l->reference.' · '.$l->name, 'url' => route('filament.admin.resources.leads.view', $l),
                    'meta' => (Lead::TYPES[$l->type] ?? $l->type).' · primită '.$age.($l->city ? ' · '.$l->city : '').($l->phone ? ' · '.$l->phone : '')];
                $push($this->recipients($l), 'uncontacted', $row, 'Necontactată: '.$l->name, 'Primită '.$age.' · '.$l->reference, 'heroicon-o-exclamation-triangle', 'danger');
                $this->markAlerted($l);
            }

            $offers = $due(Lead::where('status', 'offer_sent')->where('stage_changed_at', '<', now()->subDays($days))
                ->whereDoesntHave('activities', fn ($a) => $a->whereIn('type', ['call', 'email', 'note'])->where('created_at', '>=', now()->subDays($days))))
                ->with('assignee')->get();
            foreach ($offers as $l) {
                $since = $l->stage_changed_at->locale('ro')->diffForHumans(['parts' => 1]);
                $row = ['title' => $l->reference.' · '.$l->name, 'url' => route('filament.admin.resources.leads.view', $l),
                    'meta' => 'ofertă transmisă '.$since.($l->estimated_value ? ' · '.number_format((float) $l->estimated_value, 0, ',', '.').' lei' : '')];
                $push($this->recipients($l), 'offers', $row, 'Ofertă fără răspuns: '.$l->name, 'Transmisă '.$since.' — sună clientul', 'heroicon-o-clock', 'warning');
                $this->markAlerted($l);
            }
        }

        foreach ($out as $entry) {
            $u = $entry['user'];
            $groups = ['tasks' => $entry['tasks'] ?? [], 'uncontacted' => $entry['uncontacted'] ?? [], 'offers' => $entry['offers'] ?? []];
            $this->line(sprintf('%s: %d sarcini, %d necontactate, %d oferte', $u->email, count($groups['tasks']), count($groups['uncontacted']), count($groups['offers'])));
            if (! $this->option('dry-run')) {
                Mail::to($u->email, $u->name)->queue(new CrmAlertsMail($u, $groups));
            }
        }
        if (! $out) {
            $this->line('Nimic de semnalat.');
        }

        return self::SUCCESS;
    }

    /** The person responsible, or everyone who manages the CRM when nobody is. */
    protected function recipients(Lead $l): Collection
    {
        return $l->assignee && $l->assignee->is_active ? collect([$l->assignee]) : $this->managers();
    }

    protected function managers(): Collection
    {
        return $this->managers ??= User::where('is_active', true)
            ->where(fn ($q) => $q->permission('crm.manage')->orWhereHas('roles', fn ($r) => $r->where('name', 'super-admin')))->get();
    }

    protected function markAlerted(Lead $l): void
    {
        if (! $this->option('dry-run')) {
            $l->forceFill(['alerted_at' => now()])->saveQuietly();
        }
    }
}
