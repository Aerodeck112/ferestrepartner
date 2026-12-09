<?php

namespace App\Filament\Resources\AiSuggestions\Pages;

use App\Filament\Resources\AiSuggestions\AiSuggestionResource;
use App\Models\AiSuggestion;
use App\Models\PageTranslation;
use App\Services\Ai\ContentWriter;
use App\Support\Locales;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Schemas\Components\Text;

/** @property AiSuggestion $record */
class ViewAiSuggestion extends ViewRecord
{
    protected static string $resource = AiSuggestionResource::class;

    public function getTitle(): string
    {
        return (AiSuggestion::KINDS[$this->record->kind] ?? 'Sugestie').' · '.$this->record->subjectTitle().' · '.strtoupper($this->record->locale);
    }

    /** Called by the poll while the text is generated. */
    public function refreshSuggestion(): void
    {
        $this->record->refresh();
    }

    protected function getHeaderActions(): array
    {
        $r = fn () => $this->record;

        return [
            Action::make('apply')->label('Aplică')->icon('heroicon-o-check-circle')->color('success')
                ->visible(fn () => auth()->user()->can('apply', $r()))
                ->modalHeading(fn () => match ($r()->kind) {
                    'translation' => 'Aplică traducerea',
                    'geo_draft' => 'Aplică ciorna în pagina locală',
                    default => 'Aplică descrierea pentru Google',
                })
                ->modalDescription(fn () => match ($r()->kind) {
                    'translation' => 'Textele propuse se scriu în pagină, în limba aleasă. Le poți corecta apoi în editorul paginii.',
                    'geo_draft' => 'Corectează textul aici înainte de aplicare. Părțile bifate se scriu în pagină; secțiunile se adaugă după conținutul existent, iar întrebările după cele existente. Starea paginii (ciornă / publicată) nu se schimbă.',
                    default => 'Poți corecta descrierea înainte de aplicare.',
                })
                ->modalWidth(fn () => $r()->kind === 'geo_draft' ? '4xl' : 'lg')
                ->modalSubmitActionLabel('Aplică')
                ->fillForm(fn () => $this->formDefaults())
                ->schema(fn () => $this->applySchema())
                ->action(function (array $data) use ($r) {
                    try {
                        $note = app(ContentWriter::class)->apply($r(), $data);
                    } catch (\RuntimeException $e) {
                        Notification::make()->title($e->getMessage())->danger()->send();

                        return;
                    }
                    Notification::make()->title('Sugestia a fost aplicată')->body($note)->{$note ? 'warning' : 'success'}()->persistent((bool) $note)->send();
                    $this->redirect($r()->subjectUrl() ?? AiSuggestionResource::getUrl('index'));
                }),
            Action::make('reject')->label('Respinge')->icon('heroicon-o-x-circle')->color('gray')
                ->visible(fn () => auth()->user()->can('apply', $r()))
                ->requiresConfirmation()->modalDescription('Pagina rămâne neschimbată.')
                ->action(function () use ($r) {
                    $r()->fill(['status' => 'rejected', 'reviewed_by' => auth()->id(), 'reviewed_at' => now()])->save();
                    Notification::make()->title('Sugestie respinsă')->success()->send();
                    $this->redirect(AiSuggestionResource::getUrl('index'));
                }),
            ActionGroup::make([
                Action::make('again')->label('Generează din nou')->icon('heroicon-o-arrow-path')
                    ->visible(fn () => ContentWriter::available() && $r()->subject && ! $r()->subject->trashed() && in_array($r()->status, ['pending', 'failed', 'rejected'], true))
                    ->requiresConfirmation()->modalDescription('Se face o nouă cerere către furnizorul AI (cost estimat în Partner AI › Setări). Sugestia actuală se înlocuiește.')
                    ->action(function () use ($r) {
                        $new = ContentWriter::queue($r()->kind, $r()->subject, $r()->locale);
                        $this->redirect(AiSuggestionResource::getUrl('view', ['record' => $new]));
                    }),
                Action::make('page')->label('Deschide pagina')->icon('heroicon-o-pencil-square')->url(fn () => $r()->subjectUrl())->visible(fn () => (bool) $r()->subjectUrl()),
                DeleteAction::make()->label('Șterge')->successRedirectUrl(AiSuggestionResource::getUrl('index')),
            ])->label('Mai mult')->icon('heroicon-o-ellipsis-vertical')->button()->color('gray'),
        ];
    }

    protected function formDefaults(): array
    {
        $s = $this->record;
        $p = (array) $s->proposed;

        return match ($s->kind) {
            'translation' => ['status' => PageTranslation::where('page_id', $s->subject_id)->where('locale', $s->locale)->where('status', '!=', 'draft')->exists() ? 'review' : 'draft'],
            'geo_draft' => $p + ['use' => array_values(array_filter(['intro', 'sections', 'travel_info', 'faq', 'meta'], function ($k) use ($s, $p) {
                $cur = (array) $s->current;

                return match ($k) {
                    'meta' => blank($cur['meta_description'] ?? null) && filled($p['meta_description'] ?? null),
                    'sections' => ($p['sections'] ?? []) !== [],
                    'faq' => ($p['faq'] ?? []) !== [],
                    default => blank($cur[$k] ?? null) && filled($p[$k] ?? null),
                };
            }))],
            default => ['meta_description' => $p['meta_description'] ?? ''],
        };
    }

    protected function applySchema(): array
    {
        $s = $this->record;
        $flags = (bool) $s->flags;
        $check = Checkbox::make('checked')->label('Am citit textul și am verificat ce este semnalat')->visible($flags)->accepted($flags);

        return match ($s->kind) {
            'translation' => array_values(array_filter([
                ContentWriter::stale($s) ? Text::make('Textul în română s-a schimbat după generare: generează traducerea din nou („Mai mult”).')->color('danger') : null,
                Select::make('status')->label('Cum apare traducerea')->required()->native(false)->options([
                    'draft' => 'Ciornă — nu apare pe site până o publici din „Traduceri”',
                    'review' => 'De revizuit — apare pe site, urmează verificarea unui vorbitor nativ',
                ])->helperText(Locales::find($s->locale)?->is_active ? null : 'Limba este inactivă: pagina nu apare pe site până nu activezi limba.'),
                $check,
            ])),
            'geo_draft' => [
                CheckboxList::make('use')->label('Ce se scrie în pagină')->columns(3)->options([
                    'intro' => 'Introducerea (o înlocuiește)', 'sections' => 'Secțiunile (se adaugă)', 'travel_info' => 'Deplasare și montaj (înlocuiește)',
                    'faq' => 'Întrebările (se adaugă)', 'meta' => 'Titlul și descrierea Google (le înlocuiește)',
                ]),
                Textarea::make('intro')->label('Introducere')->rows(3)->maxLength(600),
                Repeater::make('sections')->label('Secțiuni')->collapsible()->reorderableWithButtons()->defaultItems(0)->addActionLabel('Adaugă secțiune')
                    ->itemLabel(fn (array $state) => $state['heading'] ?? null)
                    ->schema([TextInput::make('heading')->label('Subtitlu')->maxLength(160), Textarea::make('text')->label('Text')->rows(4)->required()]),
                Textarea::make('travel_info')->label('Deplasare și montaj în zonă')->rows(3)->maxLength(3000)
                    ->helperText('Fără prețuri sau termene garantate. Dacă e gol, scrie-l tu în pagină.'),
                Repeater::make('faq')->label('Întrebări frecvente')->collapsible()->reorderableWithButtons()->defaultItems(0)->addActionLabel('Adaugă întrebare')
                    ->itemLabel(fn (array $state) => $state['q'] ?? null)
                    ->schema([TextInput::make('q')->label('Întrebarea')->required()->maxLength(200), Textarea::make('a')->label('Răspunsul')->required()->rows(3)]),
                TextInput::make('meta_title')->label('Titlu în Google')->maxLength(70),
                Textarea::make('meta_description')->label('Descriere în Google')->rows(2)->maxLength(170),
                $check,
            ],
            default => [
                Textarea::make('meta_description')->label('Descriere în Google')->rows(3)->required()->maxLength(170)
                    ->helperText('Google afișează aproximativ 155 de caractere.'),
                $check,
            ],
        };
    }
}
