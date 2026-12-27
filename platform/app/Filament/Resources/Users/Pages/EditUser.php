<?php

namespace App\Filament\Resources\Users\Pages;

use App\Filament\Resources\Users\UserResource;
use App\Models\User;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class EditUser extends EditRecord
{
    protected static string $resource = UserResource::class;

    protected function mutateFormDataBeforeFill(array $data): array
    {
        $data['role'] = $this->record->roles->first()?->name;
        unset($data['password']);

        return $data;
    }

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        /** @var User $record */
        $me = auth()->user();
        $role = $data['role'] ?? $record->roles->first()?->name;
        $wasSuper = $record->hasRole('super-admin');
        if ($role !== $record->roles->first()?->name) {
            abort_unless(array_key_exists($role, UserResource::assignableRoles()), 403);
            if ($wasSuper && User::role('super-admin')->where('is_active', true)->count() <= 1) {
                throw ValidationException::withMessages(['data.role' => 'Trebuie să rămână cel puțin un super-admin activ.']);
            }
        }
        if ($record->is($me)) {
            $data['is_active'] = true; // nobody locks themselves out
            if ($role !== $record->roles->first()?->name && $wasSuper) {
                throw ValidationException::withMessages(['data.role' => 'Nu îți poți retrage singur rolul de super-admin.']);
            }
        }
        // a new password or a deactivated account ends that person's other sessions and "remember me" logins
        $endSessions = ! $record->is($me) && (filled($data['password'] ?? null) || (array_key_exists('is_active', $data) && ! $data['is_active']));
        $record->fill(collect($data)->only(['name', 'email', 'password', 'is_active'])->all());
        if ($endSessions) {
            $record->setRememberToken(Str::random(60));
            if (config('session.driver') === 'database') {
                DB::table(config('session.table', 'sessions'))->where('user_id', $record->getKey())->delete();
            }
        }
        $record->save();
        $record->syncRoles([$role]);

        return $record;
    }

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make()->visible(fn () => ! $this->record->is(auth()->user())
                && ! ($this->record->hasRole('super-admin') && User::role('super-admin')->count() <= 1)),
        ];
    }
}
