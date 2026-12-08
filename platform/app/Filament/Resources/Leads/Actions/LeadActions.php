<?php

namespace App\Filament\Resources\Leads\Actions;

use App\Models\Lead;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;

/** Quick CRM actions shared by the list and the detail page. */
class LeadActions
{
    public static function status(): Action
    {
        return Action::make('status')->label('Schimbă starea')->icon('heroicon-o-arrow-path')->color('gray')
            ->authorize('update')
            ->fillForm(fn (Lead $record) => ['status' => $record->status])
            ->schema([
                Select::make('status')->label('Stare nouă')->options(Lead::STATUSES)->required()->native(false),
                Textarea::make('note')->label('Notă (opțional)')->rows(3),
            ])
            ->action(function (Lead $record, array $data) {
                $record->setStatus($data['status'], auth()->user(), $data['note'] ?? null);
                $record->load('activities');
                Notification::make()->title('Stare actualizată')->success()->send();
            });
    }

    public static function note(): Action
    {
        return Action::make('note')->label('Adaugă notă')->icon('heroicon-o-chat-bubble-left-ellipsis')->color('gray')
            ->authorize('update')
            ->schema([
                Select::make('type')->label('Tip')->options(['note' => 'Notă', 'call' => 'Apel telefonic', 'email' => 'E-mail trimis'])->default('note')->required()->native(false),
                Textarea::make('body')->label('Text')->required()->rows(4),
            ])
            ->action(function (Lead $record, array $data) {
                $record->activities()->create(['user_id' => auth()->id(), 'type' => $data['type'], 'body' => $data['body']]);
                if (in_array($data['type'], ['call', 'email'], true) && $record->status === 'new') {
                    $record->setStatus('contacted', auth()->user());
                }
                $record->load('activities');
                Notification::make()->title('Notă salvată')->success()->send();
            });
    }

    public static function call(): Action
    {
        return Action::make('call')->label('Sună')->icon('heroicon-o-phone')->color('success')
            ->url(fn (Lead $record) => 'tel:'.preg_replace('/[^0-9+]/', '', (string) $record->phone))
            ->visible(fn (Lead $record) => filled($record->phone));
    }

    public static function whatsapp(): Action
    {
        return Action::make('whatsapp')->label('WhatsApp')->icon('heroicon-o-chat-bubble-oval-left')->color('gray')
            ->url(fn (Lead $record) => 'https://wa.me/'.self::waNumber($record->phone), shouldOpenInNewTab: true)
            ->visible(fn (Lead $record) => filled($record->phone));
    }

    public static function email(): Action
    {
        return Action::make('email')->label('E-mail')->icon('heroicon-o-envelope')->color('gray')
            ->url(fn (Lead $record) => 'mailto:'.$record->email);
    }

    /** Romanian mobile numbers written as 07xx… become 407xx… for wa.me. */
    public static function waNumber(?string $phone): string
    {
        $d = preg_replace('/\D/', '', (string) $phone);
        if (str_starts_with($d, '00')) {
            $d = substr($d, 2);
        } elseif (str_starts_with($d, '0')) {
            $d = '40'.substr($d, 1);
        }

        return $d;
    }
}
