<?php

namespace App\Filament\Resources\Leads\Schemas;

use App\Filament\Resources\Companies\CompanyResource;
use App\Filament\Resources\Contacts\ContactResource;
use App\Models\Lead;
use App\Models\LeadActivity;
use App\Models\LeadTask;
use App\Support\Configurator;
use App\Support\LeadScore;
use App\Support\SafeMarkdown;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Support\HtmlString;

class LeadInfolist
{
    public static function configure(Schema $schema): Schema
    {
        $opts = fn (string $g) => fn ($state) => collect((array) $state)->map(fn ($k) => trans("forms.options.$g.$k", [], 'ro'))->implode(', ');

        return $schema->columns(3)->components([
            Section::make(fn (Lead $r) => match ($r->type) {
                'quote' => 'Cerere de ofertă', 'configurator' => 'Proiect din configurator', default => 'Mesaj din formularul de contact'
            })
                ->description(fn (Lead $r) => ($r->reference ? $r->reference.' · ' : '').'Primită '.$r->created_at->timezone('Europe/Bucharest')->format('d.m.Y, H:i').' · pagina în '.strtoupper($r->locale))
                ->columnSpan(2)->columns(2)->schema([
                    TextEntry::make('name')->label('Nume')->weight('bold')->size('lg')
                        ->url(fn (Lead $r) => $r->contact ? ContactResource::getUrl('view', ['record' => $r->contact]) : null)
                        ->helperText(fn (Lead $r) => $r->contact && ($n = $r->contact->leads()->count()) > 1 ? "Fișa contactului: $n solicitări în total" : ($r->contact ? 'Deschide fișa contactului' : null)),
                    TextEntry::make('company')->label('Companie')->placeholder('—')
                        ->url(fn (Lead $r) => $r->companyRecord ? CompanyResource::getUrl('view', ['record' => $r->companyRecord]) : null),
                    TextEntry::make('phone')->label('Telefon')->placeholder('—')->copyable()
                        ->url(fn (Lead $r) => $r->phone ? 'tel:'.preg_replace('/[^0-9+]/', '', $r->phone) : null),
                    TextEntry::make('email')->label('E-mail')->copyable()->url(fn (Lead $r) => 'mailto:'.$r->email),
                    TextEntry::make('preferred_contact')->label('Preferă să fie contactat prin')->placeholder('—')
                        ->formatStateUsing(fn ($state) => trans("forms.options.contact_methods.$state", [], 'ro')),
                    TextEntry::make('subject')->label('Subiect')->placeholder('—')->visible(fn (Lead $r) => $r->type === 'contact')
                        ->formatStateUsing(fn ($state) => trans("forms.options.subjects.$state", [], 'ro')),
                    TextEntry::make('products')->label('Produse')->columnSpanFull()->visible(fn (Lead $r) => $r->type === 'quote')
                        ->formatStateUsing($opts('products'))->badge()->separator(','),
                    TextEntry::make('client_type')->label('Cine solicită')->placeholder('—')->visible(fn (Lead $r) => $r->type !== 'contact')
                        ->formatStateUsing(fn ($state) => trans("configurator.options.client_types.$state", [], 'ro')),
                    TextEntry::make('project_type')->label('Tip proiect')->placeholder('—')->visible(fn (Lead $r) => $r->type !== 'contact')
                        ->formatStateUsing(fn ($state) => trans("forms.options.project_types.$state", [], 'ro')),
                    TextEntry::make('project_stage')->label('Stadiul proiectului')->placeholder('—')->visible(fn (Lead $r) => $r->type !== 'contact')
                        ->formatStateUsing(fn ($state) => trans("forms.options.project_stages.$state", [], 'ro')),
                    TextEntry::make('openings')->label('Nr. aproximativ de elemente')->placeholder('—')->visible(fn (Lead $r) => $r->type === 'quote'),
                    TextEntry::make('dimensions')->label('Dimensiuni aproximative')->placeholder('—')->visible(fn (Lead $r) => $r->type === 'quote')
                        ->formatStateUsing(fn ($state) => new HtmlString(nl2br(e($state)))),
                    TextEntry::make('location')->label('Localitate')->placeholder('—')
                        ->state(fn (Lead $r) => trim($r->city.($r->county ? ', jud. '.$r->county : '').($r->country && $r->country !== 'RO' ? ', '.Configurator::countryName($r->country, 'ro') : ''), ', ') ?: null),
                    TextEntry::make('services')->label('Servicii')->placeholder('—')->visible(fn (Lead $r) => $r->type !== 'contact')
                        ->formatStateUsing($opts('services')),
                    TextEntry::make('timeline')->label('Termen dorit')->placeholder('—')->visible(fn (Lead $r) => $r->type !== 'contact')
                        ->formatStateUsing(fn ($state) => trans("configurator.options.timelines.$state", [], 'ro')),
                    TextEntry::make('budget')->label('Buget orientativ (declarat de client)')->placeholder('—')->visible(fn (Lead $r) => $r->type !== 'contact')
                        ->formatStateUsing(fn ($state) => trans("forms.options.budgets.$state", [], 'ro')),
                    TextEntry::make('items')->label(fn (Lead $r) => 'Elemente: '.Configurator::count($r->items ?? [], 'ro'))
                        ->columnSpanFull()->visible(fn (Lead $r) => $r->type === 'configurator' && $r->items)
                        ->state(fn (Lead $r) => self::itemsHtml($r)),
                    TextEntry::make('message')->label(fn (Lead $r) => $r->type === 'contact' ? 'Mesaj' : 'Descrierea proiectului')
                        ->placeholder('—')->columnSpanFull()->prose()
                        ->formatStateUsing(fn ($state) => new HtmlString(nl2br(e($state)))),
                    RepeatableEntry::make('files')->label('Fișiere atașate')->columnSpanFull()->visible(fn (Lead $r) => $r->files->isNotEmpty())
                        ->schema([
                            TextEntry::make('original_name')->hiddenLabel()->icon('heroicon-o-paper-clip')->color('primary')
                                ->url(fn ($record) => route('lead.file', $record), shouldOpenInNewTab: true)
                                ->suffix(fn ($record) => ' · '.number_format($record->size / 1048576, 1, ',', '.').' MB'),
                        ])->contained(false),
                ]),
            Section::make('Urmărire')->columnSpan(1)->schema([
                TextEntry::make('status')->label('Etapă')->badge()
                    ->formatStateUsing(fn ($state) => Lead::STATUSES[$state] ?? $state)
                    ->color(fn ($state) => self::statusColor($state))
                    ->helperText(fn (Lead $r) => collect([
                        $r->stage_changed_at ? 'din '.$r->stage_changed_at->timezone('Europe/Bucharest')->format('d.m.Y') : null,
                        $r->lost_reason ? 'motiv: '.Lead::LOST_REASONS[$r->lost_reason] : null,
                    ])->filter()->implode(' · ') ?: null),
                TextEntry::make('priority')->label('Prioritate')->badge()
                    ->formatStateUsing(fn ($state) => Lead::PRIORITIES[$state] ?? $state)->color(fn ($state) => self::priorityColor($state)),
                TextEntry::make('score')->label('Scor orientativ')->badge()->color(fn ($state) => LeadScore::color($state))
                    ->suffix(' / 100')
                    ->helperText(fn (Lead $r) => collect($r->score_reasons ?? [])->map(fn ($x) => '+'.$x[0].' '.$x[1])->implode(' · ') ?: null),
                TextEntry::make('tags')->label('Etichete')->badge()->placeholder('—'),
                TextEntry::make('assignee.name')->label('Responsabil')->placeholder('Nealocat'),
                TextEntry::make('estimated_value')->label('Valoare estimată')->placeholder('—')->money('RON', locale: 'ro'),
                TextEntry::make('first_contacted_at')->label('Primul contact')->placeholder('—')->dateTime('d.m.Y H:i', 'Europe/Bucharest'),
                TextEntry::make('source')->label('Sursă')
                    ->state(fn (Lead $r) => collect([
                        is_string($r->utm['utm_source'] ?? null) ? 'utm: '.$r->utm['utm_source'].(isset($r->utm['utm_medium']) ? ' / '.$r->utm['utm_medium'] : '').(isset($r->utm['utm_campaign']) ? ' / '.$r->utm['utm_campaign'] : '') : null,
                        isset($r->utm['gclid']) ? 'Google Ads (gclid)' : null,
                        isset($r->utm['fbclid']) ? 'Facebook (fbclid)' : null,
                        $r->referrer ? 'venit de pe: '.parse_url($r->referrer, PHP_URL_HOST) : null,
                    ])->filter()->implode("\n") ?: 'Direct / necunoscut'),
                TextEntry::make('source_page')->label('Pagina formularului')->placeholder('—')->limit(60)
                    ->url(fn (Lead $r) => $r->source_page && ($path = SafeMarkdown::internal($r->source_page)) ? url($path) : null, shouldOpenInNewTab: true),
                TextEntry::make('consent_at')->label('Acord GDPR')->dateTime('d.m.Y H:i', 'Europe/Bucharest')
                    ->helperText(fn (Lead $r) => $r->consent_text),
                TextEntry::make('marketing_consent_at')->label('Acord marketing (opțional)')->placeholder('Nu')
                    ->dateTime('d.m.Y H:i', 'Europe/Bucharest')->prefix('Da, ')
                    ->helperText(fn (Lead $r) => $r->marketing_consent_text),
            ]),
            Section::make('Sarcini și programări')->columnSpanFull()->visible(fn (Lead $r) => $r->tasks()->exists())->schema([
                RepeatableEntry::make('tasks')->hiddenLabel()->contained(false)->schema([
                    TextEntry::make('title')->hiddenLabel()
                        ->icon(fn (LeadTask $t) => $t->done_at ? 'heroicon-o-check-circle' : ($t->isOverdue() ? 'heroicon-o-exclamation-triangle' : 'heroicon-o-clock'))
                        ->iconColor(fn (LeadTask $t) => $t->done_at ? 'success' : ($t->isOverdue() ? 'danger' : 'gray'))
                        ->helperText(fn (LeadTask $t) => collect([
                            LeadTask::TYPES[$t->type] ?? $t->type,
                            $t->due_at->timezone('Europe/Bucharest')->format('d.m.Y H:i'),
                            $t->location, $t->assignee?->name,
                            $t->done_at ? 'făcută '.$t->done_at->timezone('Europe/Bucharest')->format('d.m.Y') : ($t->isOverdue() ? 'întârziată' : null),
                        ])->filter()->implode(' · ')),
                ]),
            ]),
            Section::make('Istoric')->columnSpanFull()->schema([
                RepeatableEntry::make('activities')->hiddenLabel()->contained(false)->schema([
                    TextEntry::make('body')->hiddenLabel()
                        ->state(fn (LeadActivity $a) => self::activityText($a))
                        ->helperText(fn (LeadActivity $a) => ($a->user?->name ?? 'Sistem').' · '.$a->created_at->timezone('Europe/Bucharest')->format('d.m.Y H:i')),
                ]),
            ]),
        ]);
    }

    /** Configurator elements: indicative drawing + full description, as the client sent them. */
    public static function itemsHtml(Lead $r): HtmlString
    {
        $rows = collect($r->items ?? [])->values()->map(fn ($it, $i) => '<li style="display:flex;gap:1rem;align-items:flex-start;padding:.75rem 0;border-top:1px solid rgba(127,127,127,.2)">'
            .'<div style="flex:none;width:150px;background:#eef2f1;padding:6px">'.Configurator::sketch($it, 138).'</div>'
            .'<div><strong>Element '.($i + 1).'</strong><br>'.e(Configurator::describe($it, 'ro')).'</div></li>')->implode('');

        return new HtmlString('<ol style="list-style:none;margin:0;padding:0">'.$rows.'</ol>');
    }

    public static function statusColor(?string $s): string
    {
        return match ($s) {
            'new' => 'danger',
            'contacted', 'qualifying', 'measurement' => 'warning',
            'offer_prep', 'offer_sent', 'negotiation' => 'info',
            'contract', 'production', 'installation', 'completed' => 'success',
            default => 'gray',
        };
    }

    public static function priorityColor(?string $p): string
    {
        return match ($p) {
            'urgent' => 'danger', 'high' => 'warning', 'low' => 'gray', default => 'info'
        };
    }

    protected static function activityText(LeadActivity $a): string
    {
        if ($a->type === 'status') {
            $from = Lead::STATUSES[$a->meta['from'] ?? ''] ?? '—';
            $to = Lead::STATUSES[$a->meta['to'] ?? ''] ?? '—';

            $why = isset($a->meta['reason']) ? ' (motiv: '.(Lead::LOST_REASONS[$a->meta['reason']] ?? $a->meta['reason']).')' : '';

            return "Etapă: {$from} → {$to}{$why}".($a->body ? " — {$a->body}" : '');
        }
        $prefix = ['note' => 'Notă', 'call' => 'Apel', 'email' => 'E-mail'][$a->type] ?? null;

        return ($prefix ? $prefix.': ' : '').$a->body;
    }
}
