<?php

namespace App\Filament\Resources\AiKnowledge;

use App\Filament\Resources\AiKnowledge\Pages\ManageAiKnowledge;
use App\Models\AiKnowledge;
use App\Services\Ai\KnowledgeBase;
use App\Support\Locales;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Support\Str;

/**
 * "Documentație aprobată" for Partner AI (brief §14): FAQ answers, technical sheet text, catalog descriptions,
 * conditions. A text is used by the assistant only after someone with the AI permission approves it.
 */
class AiKnowledgeResource extends Resource
{
    protected static ?string $model = AiKnowledge::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBookOpen;

    protected static string|\UnitEnum|null $navigationGroup = 'Partner AI';

    protected static ?int $navigationSort = 2;

    protected static ?string $navigationLabel = 'Cunoștințe aprobate';

    protected static ?string $modelLabel = 'text aprobat';

    protected static ?string $pluralModelLabel = 'Cunoștințe aprobate';

    protected static ?string $slug = 'partner-ai/cunostinte';

    public static function canAccess(): bool
    {
        return auth()->user()?->can('ai.manage') ?? false;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            TextInput::make('title')->label('Titlu / întrebare')->required()->maxLength(250)->columnSpanFull(),
            Select::make('kind')->label('Tip')->options(AiKnowledge::KINDS)->required()->default('faq'),
            Select::make('locale')->label('Limba')->options(collect(Locales::activeCodes())->mapWithKeys(fn ($c) => [$c => strtoupper($c)]))->required()->default('ro'),
            Textarea::make('body')->label('Text')->required()->rows(10)->maxLength(20000)->columnSpanFull()
                ->helperText('Scrie doar informații verificate. Prețurile, termenele, garanțiile și valorile tehnice scrise aici pot fi citate de asistent.'),
            TextInput::make('url')->label('Pagină sau document pentru detalii (opțional)')->maxLength(500)->columnSpanFull()
                ->rule('nullable')->rule('regex:/^(\/|https?:\/\/)/')->validationMessages(['regex' => 'O adresă care începe cu / sau https://']),
            Toggle::make('is_active')->label('Activ')->default(true),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->defaultSort('updated_at', 'desc')
            ->columns([
                TextColumn::make('title')->label('Titlu')->searchable()->wrap()->description(fn (AiKnowledge $r) => Str::limit($r->body, 110)),
                TextColumn::make('kind')->label('Tip')->formatStateUsing(fn ($state) => AiKnowledge::KINDS[$state] ?? $state)->badge()->color('gray'),
                TextColumn::make('locale')->label('Limba')->formatStateUsing(fn ($state) => strtoupper($state)),
                TextColumn::make('approved_at')->label('Aprobat')->since()->placeholder('Neaprobat — nu e folosit')
                    ->description(fn (AiKnowledge $r) => $r->approver?->name),
                IconColumn::make('is_active')->label('Activ')->boolean(),
            ])
            ->filters([
                SelectFilter::make('kind')->label('Tip')->options(AiKnowledge::KINDS),
                SelectFilter::make('approved')->label('Aprobare')->options(['yes' => 'Aprobate', 'no' => 'Neaprobate'])
                    ->query(fn ($query, array $data) => match ($data['value'] ?? null) {
                        'yes' => $query->whereNotNull('approved_at'), 'no' => $query->whereNull('approved_at'), default => $query
                    }),
            ])
            ->recordActions([
                Action::make('approve')->label('Aprobă')->icon('heroicon-o-check-badge')->color('success')
                    ->visible(fn (AiKnowledge $r) => ! $r->approved_at)
                    ->requiresConfirmation()->modalDescription('Textul devine sursă pentru răspunsurile asistentului de pe site.')
                    ->action(function (AiKnowledge $r) {
                        $r->update(['approved_at' => now(), 'approved_by' => auth()->id()]);
                        app(KnowledgeBase::class)->refreshKnowledge();
                    }),
                EditAction::make()->label('Editează')->after(fn () => app(KnowledgeBase::class)->refreshKnowledge()),
                DeleteAction::make()->label('Șterge')->after(fn () => app(KnowledgeBase::class)->refreshKnowledge()),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageAiKnowledge::route('/')];
    }
}
