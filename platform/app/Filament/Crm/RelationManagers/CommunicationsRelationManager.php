<?php

namespace App\Filament\Crm\RelationManagers;

use App\Filament\Crm\Crm;
use App\Models\Communication;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** Istoric comunicări on a contact, company, opportunity or project. */
class CommunicationsRelationManager extends RelationManager
{
    protected static string $relationship = 'communications';

    protected static ?string $title = 'Comunicări';

    protected static ?string $modelLabel = 'comunicare';

    protected static ?string $pluralModelLabel = 'comunicări';

    public function isReadOnly(): bool
    {
        return false;
    }

    public static function getBadge(Model $ownerRecord, string $pageClass): ?string
    {
        return (string) ($ownerRecord->communications()->count() ?: '') ?: null;
    }

    public function form(Schema $schema): Schema
    {
        return $schema->columns(1)->components(Crm::communicationFields());
    }

    public function table(Table $table): Table
    {
        return self::configureTable($table)
            ->headerActions([
                CreateAction::make()->label('Înregistrează comunicare')->modalHeading('Înregistrează o comunicare')
                    ->mutateDataUsing(fn (array $data) => $data + ['user_id' => auth()->id()]),
            ])
            ->recordActions([EditAction::make(), DeleteAction::make()]);
    }

    /** Also used by the global "Istoric comunicări" list. */
    public static function configureTable(Table $table, bool $withRecord = true, array $extraFilters = []): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['user', 'contact', 'company', 'lead', 'opportunity', 'project']))
            ->defaultSort('occurred_at', 'desc')
            ->columns(array_values(array_filter([
                TextColumn::make('occurred_at')->label('Când')->dateTime('d.m.Y, H:i', Crm::TZ)->sortable()
                    ->description(fn (Communication $c) => Communication::DIRECTIONS[$c->direction] ?? null),
                TextColumn::make('channel')->label('Canal')->badge()->formatStateUsing(fn ($state) => Communication::CHANNELS[$state] ?? $state)
                    ->icon(fn ($state) => Communication::ICONS[$state] ?? null)->color(fn ($state) => $state === 'whatsapp' ? 'success' : 'gray'),
                TextColumn::make('summary')->label('Ce s-a discutat')->wrap()->limit(220)->searchable(['subject', 'summary'])
                    ->description(fn (Communication $c) => $c->subject, position: 'above'),
                $withRecord ? TextColumn::make('about')->label('Despre')->wrap()
                    ->state(fn (Communication $c) => collect([$c->contact?->name, $c->company?->name, $c->lead?->reference, $c->opportunity?->title, $c->project?->reference])->filter()->unique()->implode(' · ') ?: null)
                    ->placeholder('—') : null,
                TextColumn::make('user.name')->label('Cine')->placeholder('—'),
            ])))
            ->filters([
                SelectFilter::make('channel')->label('Canal')->options(Communication::CHANNELS)->multiple(),
                SelectFilter::make('user_id')->label('Cine')->relationship('user', 'name'),
                ...$extraFilters,
            ])
            ->emptyStateHeading('Nicio comunicare înregistrată')
            ->emptyStateDescription('Notează aici apelurile, e-mailurile, mesajele și întâlnirile, ca toată echipa să știe ce s-a discutat.');
    }
}
