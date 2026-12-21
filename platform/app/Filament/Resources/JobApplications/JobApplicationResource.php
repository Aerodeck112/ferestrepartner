<?php

namespace App\Filament\Resources\JobApplications;

use App\Filament\Resources\JobApplications\Pages\ListJobApplications;
use App\Filament\Resources\JobApplications\Pages\ViewJobApplication;
use App\Models\JobApplication;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

/** Applications sent from the "Carieră" page. Kept apart from customer requests; erased after 12 months. */
class JobApplicationResource extends Resource
{
    protected static bool $hasTitleCaseModelLabel = false;

    protected static ?string $model = JobApplication::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedIdentification;

    protected static ?string $modelLabel = 'candidatură';

    protected static ?string $pluralModelLabel = 'Candidaturi';

    protected static string|\UnitEnum|null $navigationGroup = 'CRM';

    protected static ?int $navigationSort = 20;

    protected static ?string $slug = 'candidaturi';

    public static function getNavigationBadge(): ?string
    {
        try {
            $n = JobApplication::where('status', 'new')->count();
        } catch (\Throwable) {
            return null;   // the update was uploaded but the database is not updated yet
        }

        return $n ? (string) $n : null;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            Select::make('status')->label('Stare')->options(JobApplication::STATUSES)->native(false)->required(),
            Textarea::make('notes')->label('Notițe interne')->rows(4)->maxLength(5000),
        ]);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            Section::make('Candidat')->columns(2)->columnSpanFull()->schema([
                TextEntry::make('name')->label('Nume'),
                TextEntry::make('phone')->label('Telefon')->url(fn ($state) => 'tel:'.preg_replace('/[^+0-9]/', '', (string) $state)),
                TextEntry::make('email')->label('E-mail')->placeholder('—')->url(fn ($state) => $state ? 'mailto:'.$state : null),
                TextEntry::make('city')->label('Localitate')->placeholder('—'),
                TextEntry::make('experience')->label('Experiență')->formatStateUsing(fn ($state) => JobApplication::EXPERIENCE[$state] ?? $state),
                TextEntry::make('position')->label('Post'),
                TextEntry::make('cv_name')->label('CV')->placeholder('nu a atașat')
                    ->url(fn (JobApplication $r) => $r->cv_path ? route('career.cv', $r) : null, shouldOpenInNewTab: true),
                TextEntry::make('created_at')->label('Primită')->dateTime('d.m.Y H:i', 'Europe/Bucharest'),
                TextEntry::make('message')->label('Mesaj')->placeholder('—')->columnSpanFull(),
            ]),
            Section::make('Urmărire')->columns(2)->columnSpanFull()->schema([
                TextEntry::make('status')->label('Stare')->badge()->formatStateUsing(fn ($state) => JobApplication::STATUSES[$state] ?? $state),
                TextEntry::make('notes')->label('Notițe interne')->placeholder('—'),
                TextEntry::make('consent_text')->label('Acord dat')->columnSpanFull()->color('gray'),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('created_at')->label('Primită')->dateTime('d.m.Y H:i', 'Europe/Bucharest')->sortable(),
                TextColumn::make('name')->label('Nume')->searchable()->weight('bold'),
                TextColumn::make('phone')->label('Telefon')->searchable(),
                TextColumn::make('city')->label('Localitate')->placeholder('—')->toggleable(),
                TextColumn::make('experience')->label('Experiență')->formatStateUsing(fn ($state) => JobApplication::EXPERIENCE[$state] ?? $state),
                TextColumn::make('cv_path')->label('CV')->formatStateUsing(fn ($state) => $state ? 'da' : '—')->placeholder('—'),
                TextColumn::make('status')->label('Stare')->badge()->formatStateUsing(fn ($state) => JobApplication::STATUSES[$state] ?? $state)
                    ->color(fn ($state) => match ($state) {
                        'new' => 'danger', 'hired' => 'success', 'rejected' => 'gray', default => 'warning'
                    }),
            ])
            ->filters([SelectFilter::make('status')->label('Stare')->options(JobApplication::STATUSES)])
            ->recordActions([
                ViewAction::make(),
                EditAction::make()->label('Stare / notițe'),
                Action::make('cv')->label('CV')->icon(Heroicon::OutlinedArrowDownTray)->visible(fn (JobApplication $r) => (bool) $r->cv_path)
                    ->url(fn (JobApplication $r) => route('career.cv', $r), shouldOpenInNewTab: true),
                DeleteAction::make(),
            ])
            ->toolbarActions([BulkActionGroup::make([DeleteBulkAction::make()->label('Șterge selecția')])]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListJobApplications::route('/'),
            'view' => ViewJobApplication::route('/{record}'),
        ];
    }
}
