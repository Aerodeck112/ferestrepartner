<?php

namespace App\Filament\Resources\Users;

use App\Filament\Resources\Users\Pages\CreateUser;
use App\Filament\Resources\Users\Pages\EditUser;
use App\Filament\Resources\Users\Pages\ListUsers;
use App\Models\User;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Validation\Rules\Password;
use Spatie\Permission\Models\Role;

class UserResource extends Resource
{
    protected static ?string $model = User::class;

    protected static ?string $slug = 'utilizatori';

    protected static bool $hasTitleCaseModelLabel = false;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUsers;

    protected static ?string $modelLabel = 'utilizator';

    protected static ?string $pluralModelLabel = 'Utilizatori';

    protected static ?string $navigationLabel = 'Utilizatori';

    protected static string|\UnitEnum|null $navigationGroup = 'Setări';

    public const ROLES = [
        'super-admin' => 'Super-admin (tot, inclusiv actualizări)',
        'admin' => 'Administrator (tot, fără actualizări)',
        'editor' => 'Editor (pagini, meniu, media, lucrări, SEO)',
        'sales' => 'Vânzări (solicitări CRM, lucrări)',
        'marketing' => 'Marketing (SEO, redirecționări, conținut, media, vede CRM)',
    ];

    /** Roles the current user may hand out: only a super-admin can create another super-admin. */
    public static function assignableRoles(): array
    {
        return auth()->user()?->hasRole('super-admin') ? self::ROLES : array_diff_key(self::ROLES, ['super-admin' => 1]);
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            Section::make('Cont')->schema([
                TextInput::make('name')->label('Nume')->required()->maxLength(120),
                TextInput::make('email')->label('E-mail (folosit la autentificare)')->email()->required()->maxLength(190)
                    ->unique(ignoreRecord: true),
                TextInput::make('password')->label(fn (?User $record) => $record ? 'Parolă nouă (gol = rămâne cea actuală)' : 'Parolă')
                    ->password()->revealable()->required(fn (?User $record) => ! $record)
                    ->rule(Password::min(12)->letters()->mixedCase()->numbers())
                    ->dehydrated(fn (?string $state) => filled($state))
                    ->helperText('Minimum 12 caractere, cu litere mari și mici și cifre. Utilizatorul o poate schimba din profil.'),
            ]),
            Section::make('Acces')->schema([
                Select::make('role')->label('Rol')->required()->native(false)->options(fn () => self::assignableRoles())
                    ->disabled(fn (?User $record) => $record && $record->hasRole('super-admin') && ! auth()->user()->hasRole('super-admin'))
                    ->helperText('Rolul stabilește ce secțiuni vede persoana în admin.'),
                Toggle::make('is_active')->label('Cont activ')->default(true)
                    ->helperText('Un cont inactiv nu se mai poate autentifica; datele lui (note în CRM etc.) rămân.')
                    ->disabled(fn (?User $record) => $record?->is(auth()->user())),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with('roles'))
            ->columns([
                TextColumn::make('name')->label('Nume')->searchable()->description(fn (User $record) => $record->email)->weight('medium'),
                TextColumn::make('roles.name')->label('Rol')->badge()->formatStateUsing(fn (string $state) => str($state)->replace('-', ' ')->ucfirst()),
                IconColumn::make('twofa')->label('2FA')->state(fn (User $record) => $record->hasTwoFactor())->boolean()
                    ->tooltip(fn (User $record) => $record->hasTwoFactor() ? 'Autentificare în doi pași activă' : 'Fără autentificare în doi pași'),
                IconColumn::make('is_active')->label('Activ')->boolean(),
                TextColumn::make('last_login_at')->label('Ultima autentificare')->since()->placeholder('niciodată')->sortable(),
            ])
            ->recordActions([
                EditAction::make(),
                Action::make('reset2fa')->label('Resetează 2FA')->icon('heroicon-o-key')->color('warning')->requiresConfirmation()
                    ->modalDescription('Folosește doar dacă persoana și-a pierdut telefonul și codurile de rezervă. La următoarea autentificare va configura din nou aplicația.')
                    ->visible(fn (User $record) => $record->hasTwoFactor() && ! $record->is(auth()->user()) && auth()->user()->can('update', $record))
                    ->action(function (User $record) {
                        $record->forceFill(['app_authentication_secret' => null, 'app_authentication_recovery_codes' => null])->save();
                        Notification::make()->title('Autentificarea în doi pași a fost resetată')->success()->send();
                    }),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListUsers::route('/'),
            'create' => CreateUser::route('/create'),
            'edit' => EditUser::route('/{record}/edit'),
        ];
    }
}
