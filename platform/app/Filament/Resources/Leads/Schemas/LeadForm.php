<?php

namespace App\Filament\Resources\Leads\Schemas;

use App\Models\Lead;
use App\Models\User;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;

/** Used to log a request received by phone / in the showroom, and to edit the team-side fields of any request. */
class LeadForm
{
    public static function configure(Schema $schema): Schema
    {
        $opt = fn (string $g, array $keys) => collect($keys)->mapWithKeys(fn ($k) => [$k => trans("forms.options.$g.$k", [], 'ro')])->all();

        return $schema->columns(3)->components([
            Section::make('Client')->columnSpan(2)->columns(2)->schema([
                Select::make('type')->label('Tip')->required()->default('quote')->native(false)->live()
                    ->options(['quote' => 'Cerere de ofertă', 'contact' => 'Mesaj / întrebare']),
                TextInput::make('name')->label('Nume')->required()->maxLength(120),
                TextInput::make('phone')->label('Telefon')->tel()->maxLength(40),
                TextInput::make('email')->label('E-mail')->email()->required()->maxLength(190),
                TextInput::make('company')->label('Companie')->maxLength(160),
                Select::make('preferred_contact')->label('Contact preferat')->options($opt('contact_methods', Lead::CONTACT_METHODS))->native(false),
                Select::make('subject')->label('Subiect')->options($opt('subjects', Lead::SUBJECTS))->native(false)
                    ->visible(fn (Get $get) => $get('type') === 'contact'),
                CheckboxList::make('products')->label('Produse')->options($opt('products', Lead::PRODUCTS))->columns(2)->columnSpanFull()
                    ->visible(fn (Get $get) => $get('type') === 'quote'),
                Select::make('project_type')->label('Tip proiect')->options($opt('project_types', Lead::PROJECT_TYPES))->native(false)
                    ->visible(fn (Get $get) => $get('type') === 'quote'),
                TextInput::make('openings')->label('Nr. aproximativ de elemente')->numeric()->minValue(1)
                    ->visible(fn (Get $get) => $get('type') === 'quote'),
                TextInput::make('city')->label('Localitate')->maxLength(120),
                TextInput::make('county')->label('Județ')->maxLength(120),
                CheckboxList::make('services')->label('Servicii')->options($opt('services', Lead::SERVICES))->columns(3)->columnSpanFull()
                    ->visible(fn (Get $get) => $get('type') === 'quote'),
                Textarea::make('message')->label('Mesaj / descrierea proiectului')->rows(5)->columnSpanFull(),
            ]),
            Section::make('Echipă')->columnSpan(1)->schema([
                Select::make('status')->label('Stare')->required()->default('new')->options(Lead::STATUSES)->native(false),
                Select::make('assigned_to')->label('Responsabil')->native(false)->searchable()
                    ->options(fn () => User::permission('crm.manage')->orWhereHas('roles', fn ($q) => $q->where('name', 'super-admin'))->pluck('name', 'id')),
                TextInput::make('estimated_value')->label('Valoare estimată (lei)')->numeric()->minValue(0)
                    ->helperText('Completată de echipă, pentru raportare. Nu este vizibilă clientului.'),
            ]),
        ]);
    }
}
