<?php

namespace App\Filament\Resources\ProjectCategories;

use App\Filament\Resources\ProjectCategories\Pages\CreateProjectCategory;
use App\Filament\Resources\ProjectCategories\Pages\EditProjectCategory;
use App\Filament\Resources\ProjectCategories\Pages\ListProjectCategories;
use App\Filament\Resources\ProjectCategories\Schemas\ProjectCategoryForm;
use App\Filament\Resources\ProjectCategories\Tables\ProjectCategoriesTable;
use App\Models\ProjectCategory;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;

class ProjectCategoryResource extends Resource
{
    protected static bool $hasTitleCaseModelLabel = false;

    protected static ?string $model = ProjectCategory::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTag;

    protected static ?string $modelLabel = 'categorie';

    protected static ?string $pluralModelLabel = 'Categorii lucrări';

    protected static ?string $navigationLabel = 'Categorii lucrări';

    protected static string|\UnitEnum|null $navigationGroup = 'Portofoliu';

    protected static ?int $navigationSort = 2;

    public static function persist(ProjectCategory $category, array $data): ProjectCategory
    {
        $names = $data['names'] ?? [];
        unset($data['names']);
        $category->fill($data)->save();
        foreach ($names as $locale => $name) {
            filled($name)
                ? $category->saveTranslation($locale, ['name' => trim($name)])
                : $category->translations()->where('locale', $locale)->delete();
        }

        return $category;
    }

    public static function form(Schema $schema): Schema
    {
        return ProjectCategoryForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return ProjectCategoriesTable::configure($table);
    }

    public static function getRelations(): array
    {
        return [
            //
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListProjectCategories::route('/'),
            'create' => CreateProjectCategory::route('/create'),
            'edit' => EditProjectCategory::route('/{record}/edit'),
        ];
    }
}
