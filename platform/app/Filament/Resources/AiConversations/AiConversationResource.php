<?php

namespace App\Filament\Resources\AiConversations;

use App\Filament\Resources\AiConversations\Pages\ListAiConversations;
use App\Filament\Resources\AiConversations\Pages\ViewAiConversation;
use App\Filament\Resources\Leads\LeadResource;
use App\Models\AiConversation;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\ViewAction;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Support\Str;

/** Visitor conversations with Partner AI (kept for the retention period in the AI settings). */
class AiConversationResource extends Resource
{
    protected static ?string $model = AiConversation::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChatBubbleLeftRight;

    protected static string|\UnitEnum|null $navigationGroup = 'Partner AI';

    protected static ?int $navigationSort = 1;

    protected static ?string $navigationLabel = 'Conversații';

    protected static ?string $modelLabel = 'conversație';

    protected static ?string $pluralModelLabel = 'Conversații Partner AI';

    protected static ?string $slug = 'partner-ai/conversatii';

    public static function canAccess(): bool
    {
        return auth()->user()?->can('ai.manage') || auth()->user()?->can('crm.view');
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canDelete($record): bool
    {
        return auth()->user()?->can('ai.manage') ?? false;
    }

    public static function table(Table $table): Table
    {
        return $table->defaultSort('last_message_at', 'desc')
            ->modifyQueryUsing(fn ($query) => $query->with('lead')->withCount(['items as user_messages' => fn ($q) => $q->where('role', 'user')]))
            ->columns([
                TextColumn::make('first')->label('Prima întrebare')->wrap()
                    ->state(fn (AiConversation $r) => Str::limit($r->items()->where('role', 'user')->value('content'), 110))
                    ->description(fn (AiConversation $r) => $r->page ? parse_url($r->page, PHP_URL_PATH) : null),
                TextColumn::make('locale')->label('Limba')->formatStateUsing(fn ($state) => strtoupper($state)),
                TextColumn::make('user_messages')->label('Mesaje')->numeric(),
                TextColumn::make('status')->label('Rezultat')->badge()
                    ->formatStateUsing(fn ($state) => AiConversation::STATUSES[$state] ?? $state)
                    ->color(fn ($state) => match ($state) {
                        'quote' => 'success', 'handoff' => 'info', default => 'gray'
                    }),
                TextColumn::make('lead.reference')->label('Solicitare')->placeholder('—')
                    ->url(fn (AiConversation $r) => $r->lead_id && auth()->user()?->can('crm.view') ? LeadResource::getUrl('edit', ['record' => $r->lead_id]) : null),
                IconColumn::make('flagged')->label('De verificat')->boolean()->trueIcon('heroicon-o-exclamation-triangle')->trueColor('danger')->falseIcon(''),
                TextColumn::make('cost')->label('Cost estimat')->formatStateUsing(fn ($state) => '$'.number_format((float) $state, 4, ',', '.'))
                    ->visible(fn () => auth()->user()?->can('ai.manage')),
                TextColumn::make('last_message_at')->label('Ultimul mesaj')->since()->sortable(),
            ])
            ->filters([
                SelectFilter::make('status')->label('Rezultat')->options(AiConversation::STATUSES),
                TernaryFilter::make('flagged')->label('De verificat'),
                SelectFilter::make('locale')->label('Limba')->options(fn () => AiConversation::query()->distinct()->pluck('locale', 'locale')->map(fn ($l) => strtoupper($l))),
            ])
            ->recordActions([ViewAction::make()->label('Citește'), DeleteAction::make()->label('Șterge')])
            ->toolbarActions([DeleteBulkAction::make()->label('Șterge selectate')]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListAiConversations::route('/'),
            'view' => ViewAiConversation::route('/{record}'),
        ];
    }
}
