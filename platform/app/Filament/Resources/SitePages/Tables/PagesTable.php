<?php

namespace App\Filament\Resources\SitePages\Tables;

use App\Filament\Resources\SitePages\Schemas\PageForm;
use App\Models\Page;
use App\Models\PageTranslation;
use App\Services\PageSaver;
use App\Support\Locales;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Actions\RestoreAction;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class PagesTable
{
    public static function configure(Table $table): Table
    {
        $ro = Locales::default();

        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with('translations')
                ->orderBy(PageTranslation::select('path')->whereColumn('page_id', 'pages.id')->where('locale', $ro)->limit(1)))
            ->columns([
                TextColumn::make('title')->label('Pagină')
                    ->state(fn (Page $record) => $record->translations->firstWhere('locale', $ro)?->title)
                    ->description(fn (Page $record) => '/'.ltrim(($record->translations->firstWhere('locale', $ro)?->path ?? '').'/', '/'))
                    ->formatStateUsing(fn (?string $state, Page $record) => str_repeat('— ', substr_count((string) $record->translations->firstWhere('locale', $ro)?->path, '/')).$state)
                    ->searchable(query: fn (Builder $query, string $search) => $query->whereHas('translations', fn ($q) => $q->where('title', 'like', "%{$search}%")->orWhere('path', 'like', "%{$search}%")))
                    ->wrap(),
                TextColumn::make('template')->label('Tip')->badge()->color('gray')
                    ->formatStateUsing(fn (string $state) => PageForm::TEMPLATES[$state] ?? $state),
                TextColumn::make('status')->label('Stare')->badge()
                    ->formatStateUsing(fn (string $state) => $state === 'published' ? 'Publicată' : 'Ciornă')
                    ->color(fn (string $state) => $state === 'published' ? 'success' : 'warning'),
                TextColumn::make('languages')->label('Limbi')->badge()->color('gray')
                    ->state(fn (Page $record) => $record->translations->pluck('locale')->sortBy(fn ($l) => $l === $ro ? '' : $l)->map(fn ($l) => strtoupper($l))->values()->all()),
                TextColumn::make('updated_at')->label('Modificată')->since()->sortable()->toggleable(),
            ])
            ->filters([
                SelectFilter::make('status')->label('Stare')->options(['published' => 'Publicată', 'draft' => 'Ciornă']),
                SelectFilter::make('template')->label('Tip')->options(PageForm::TEMPLATES),
                TrashedFilter::make()->label('Șterse'),
            ])
            ->recordActions([
                Action::make('view')->label('Vezi')->icon('heroicon-o-arrow-top-right-on-square')->color('gray')
                    ->url(fn (Page $record) => Locales::url($record->translations->firstWhere('locale', $ro)?->path ?? '', $ro), shouldOpenInNewTab: true)
                    ->visible(fn (Page $record) => $record->status === 'published' && ! $record->trashed()),
                EditAction::make(),
                Action::make('delete')->label('Șterge')->icon('heroicon-o-trash')->color('danger')
                    ->requiresConfirmation()
                    ->modalDescription('Pagina se mută la „Șterse”. Adresele ei publice vor trimite (301) la pagina-părinte, iar subpaginile urcă un nivel.')
                    ->visible(fn (Page $record) => ! $record->trashed() && ! in_array($record->template, PageSaver::SYSTEM_TEMPLATES, true) && auth()->user()->can('delete', $record))
                    ->action(function (Page $record) {
                        app(PageSaver::class)->delete($record);
                        Notification::make()->title('Pagina a fost ștearsă')->success()->send();
                    }),
                RestoreAction::make()->after(fn () => PageSaver::flushCaches()),
            ])
            ->paginated([25, 50, 100])->defaultPaginationPageOption(100);
    }
}
