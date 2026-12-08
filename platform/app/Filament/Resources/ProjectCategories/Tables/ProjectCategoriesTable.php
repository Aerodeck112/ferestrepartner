<?php

namespace App\Filament\Resources\ProjectCategories\Tables;

use App\Models\ProjectCategory;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class ProjectCategoriesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with(['translations', 'projects:id,project_category_id']))
            ->defaultSort('sort')->reorderable('sort')
            ->columns([
                TextColumn::make('name')->label('Categorie')->state(fn (ProjectCategory $r) => $r->name('ro'))->weight('medium'),
                TextColumn::make('key')->label('Cod')->color('gray'),
                TextColumn::make('n_projects')->label('Lucrări')->state(fn (ProjectCategory $r) => $r->projects->count())->numeric()->alignEnd(),
            ])
            ->recordActions([EditAction::make()]);
    }
}
