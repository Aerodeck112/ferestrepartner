<?php

namespace App\Filament\Resources\ProjectCategories\Schemas;

use App\Models\Language;
use App\Support\Locales;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class ProjectCategoryForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Categorie')->columns(2)->schema([
                TextInput::make('key')->label('Cod intern')->required()->maxLength(64)->unique(ignoreRecord: true)
                    ->rule('regex:/^[a-z0-9-]+$/')->helperText('Litere mici, cifre și cratimă (ex.: rezidential). Folosit la filtrele din portofoliu.'),
                TextInput::make('sort')->label('Ordine')->numeric()->default(0),
            ]),
            Section::make('Denumire pe limbi')->description('Apare pe canatul din dreapta al ferestrei și în filtre.')->columns(2)->schema(
                Language::orderByDesc('is_default')->orderBy('sort')->get()->map(fn ($l) => TextInput::make('names.'.$l->code)
                    ->label($l->native_name)->maxLength(80)->required($l->code === Locales::default()))->all()
            ),
        ]);
    }
}
