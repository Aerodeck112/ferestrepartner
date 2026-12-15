<?php

namespace App\Filament\Pages;

use App\Support\DbUpdate;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;

/** Applies the database changes of an uploaded update, without a terminal (see DbUpdate). */
class DatabaseUpdate extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArrowPathRoundedSquare;

    protected static string|\UnitEnum|null $navigationGroup = 'Setări';

    protected static ?string $navigationLabel = 'Actualizare bază de date';

    protected static ?string $title = 'Actualizare bază de date';

    protected static ?string $slug = 'actualizare-baza-de-date';

    protected string $view = 'filament.pages.database-update';

    public static function canAccess(): bool
    {
        return auth()->user()?->can('settings.manage') ?? false;
    }

    public static function shouldRegisterNavigation(): bool
    {
        return static::canAccess() && DbUpdate::pending() !== [];
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('migrate')->label('Actualizează baza de date')->icon('heroicon-o-arrow-path')->color('primary')
                ->visible(fn () => DbUpdate::pending() !== [])
                ->requiresConfirmation()->modalHeading('Actualizez baza de date?')
                ->modalDescription('Se adaugă tabelele și coloanele noi venite cu actualizarea. Datele existente rămân. Durează câteva secunde. '
                    .'Recomandat: o copie de siguranță a bazei din cPanel (phpMyAdmin › Export) înainte.')
                ->action(function () {
                    $r = DbUpdate::run();
                    Notification::make()->title($r['ok'] ? 'Baza de date este la zi' : 'Actualizarea nu a reușit')
                        ->body($r['ok'] ? null : \Illuminate\Support\Str::limit($r['output'], 400))
                        ->{$r['ok'] ? 'success' : 'danger'}()->persistent()->send();
                }),
        ];
    }

    protected function getViewData(): array
    {
        return ['pending' => DbUpdate::pending()];
    }
}
