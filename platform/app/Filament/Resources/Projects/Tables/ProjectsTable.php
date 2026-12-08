<?php

namespace App\Filament\Resources\Projects\Tables;

use App\Models\Project;
use App\Models\ProjectCategory;
use Filament\Actions\Action;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ForceDeleteBulkAction;
use Filament\Actions\RestoreBulkAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class ProjectsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['translations', 'category.translations', 'cover', 'media']))
            ->defaultSort('sort')
            ->reorderable('sort')
            ->columns([
                ImageColumn::make('cover_thumb')->label('')->square()->imageSize(56)
                    ->state(fn (Project $r) => $r->coverImage()?->fallbackUrl(480)),
                TextColumn::make('title')->label('Lucrare')->weight('medium')
                    ->state(fn (Project $r) => $r->t('title', 'ro'))
                    ->description(fn (Project $r) => $r->category?->name('ro'))
                    ->searchable(query: fn (Builder $query, string $search) => $query->whereHas('translations', fn ($t) => $t->where('title', 'like', "%{$search}%"))),
                TextColumn::make('photos')->label('Fotografii')->state(fn (Project $r) => $r->media->count())->numeric()->alignEnd(),
                TextColumn::make('status')->label('Stare')->badge()
                    ->formatStateUsing(fn (string $state) => $state === 'published' ? 'Publicată' : 'Ciornă')
                    ->color(fn (string $state) => $state === 'published' ? 'success' : 'gray'),
                IconColumn::make('needs_review')->label('De verificat')->boolean()
                    ->trueIcon('heroicon-o-exclamation-triangle')->trueColor('warning')->falseIcon('heroicon-o-check')->falseColor('gray'),
                IconColumn::make('is_featured')->label('Pe prima pagină')->boolean()->toggleable(),
                TextColumn::make('updated_at')->label('Modificată')->since()->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('project_category_id')->label('Categorie')
                    ->options(fn () => ProjectCategory::with('translations')->get()->mapWithKeys(fn ($c) => [$c->id => $c->name('ro')])),
                SelectFilter::make('status')->label('Stare')->options(['published' => 'Publicată', 'draft' => 'Ciornă']),
                TernaryFilter::make('needs_review')->label('Titlu de verificat'),
                TrashedFilter::make(),
            ])
            ->recordActions([
                Action::make('view')->label('Vezi pe site')->icon('heroicon-o-arrow-top-right-on-square')->color('gray')
                    ->url(fn (Project $r) => $r->url('ro'), shouldOpenInNewTab: true)
                    ->visible(fn (Project $r) => $r->status === 'published'),
                EditAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                    ForceDeleteBulkAction::make(),
                    RestoreBulkAction::make(),
                ]),
            ]);
    }
}
