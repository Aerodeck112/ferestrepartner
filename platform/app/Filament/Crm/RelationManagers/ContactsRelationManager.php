<?php

namespace App\Filament\Crm\RelationManagers;

use App\Filament\Resources\Contacts\ContactResource;
use App\Models\Contact;
use Filament\Actions\CreateAction;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

/** People at a company. */
class ContactsRelationManager extends RelationManager
{
    protected static string $relationship = 'contacts';

    protected static ?string $title = 'Persoane de contact';

    protected static ?string $modelLabel = 'contact';

    public function isReadOnly(): bool
    {
        return false;
    }

    public static function getBadge(Model $ownerRecord, string $pageClass): ?string
    {
        return (string) ($ownerRecord->contacts()->count() ?: '') ?: null;
    }

    public function form(Schema $schema): Schema
    {
        return ContactResource::form($schema);
    }

    public function table(Table $table): Table
    {
        return ContactResource::table($table, compact: true)
            ->recordUrl(fn (Contact $record) => ContactResource::getUrl('view', ['record' => $record]))
            ->headerActions([CreateAction::make()->label('Contact nou')])
            ->recordActions([])->toolbarActions([]);
    }
}
