<?php

namespace App\Filament\Resources\Redirects\Schemas;

use App\Models\Redirect;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;

class RedirectForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->components([
            Section::make()->columns(2)->schema([
                TextInput::make('source')->label('Adresa veche')->required()->maxLength(2000)->columnSpanFull()
                    ->placeholder('/pagina-veche/')->helperText('Doar calea, începând cu „/”. Se potrivește exact (cu slash final).')
                    ->rule('starts_with:/')
                    ->rule(fn (?Redirect $record) => function (string $attr, $value, $fail) use ($record) {
                        $hash = sha1(Redirect::normalize($value));
                        if (Redirect::where('source_hash', $hash)->when($record, fn ($q) => $q->whereKeyNot($record->id))->exists()) {
                            $fail('Există deja o regulă pentru această adresă.');
                        }
                    }),
                Select::make('code')->label('Tip')->required()->default(301)->native(false)->live()
                    ->options([301 => '301 — mutată permanent', 302 => '302 — temporar', 410 => '410 — retrasă definitiv']),
                TextInput::make('target')->label('Adresa nouă')->maxLength(2000)->placeholder('/pagina-noua/')
                    ->required(fn (Get $get) => (int) $get('code') !== 410)->hidden(fn (Get $get) => (int) $get('code') === 410)
                    ->helperText('Cale internă („/...”) sau adresă completă. Nu redirecționa în masă către pagina principală.'),
                TextInput::make('reason')->label('Motiv / notă')->maxLength(255),
                Toggle::make('is_active')->label('Activă')->default(true)->inline(false),
            ]),
        ]);
    }
}
