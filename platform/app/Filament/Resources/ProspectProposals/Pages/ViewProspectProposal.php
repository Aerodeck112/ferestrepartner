<?php

namespace App\Filament\Resources\ProspectProposals\Pages;

use App\Filament\Resources\ProspectProposals\ProspectProposalResource;
use App\Models\Communication;
use App\Models\ProspectProposal;
use App\Models\User;
use App\Services\Prospecting\ProposalWriter;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;

/** @property ProspectProposal $record */
class ViewProspectProposal extends ViewRecord
{
    protected static string $resource = ProspectProposalResource::class;

    public function getTitle(): string
    {
        return 'Propunere pentru '.$this->record->prospect->name;
    }

    protected function getHeaderActions(): array
    {
        $r = fn () => $this->record;

        return [
            Action::make('submit')->label('Trimite la aprobare')->icon('heroicon-o-paper-airplane')
                ->visible(fn () => in_array($r()->status, ['draft', 'rejected'], true) && auth()->user()->can('prospecting.manage'))
                ->requiresConfirmation()->modalDescription('Un administrator primește o notificare și citește propunerea înainte de a fi trimisă.')
                ->action(function () use ($r) {
                    $r()->update(['status' => 'pending', 'review_note' => null]);
                    $r()->prospect->log('proposal', 'Propunere trimisă la aprobare.');
                    $approvers = User::where('is_active', true)->get()->filter(fn (User $u) => $u->id !== auth()->id() && $u->can('prospecting.approve'));
                    foreach ($approvers as $u) {
                        Notification::make()->title('Propunere de aprobat: '.$r()->prospect->name)->icon('heroicon-o-document-text')
                            ->actions([Action::make('open')->label('Citește')->url(ProspectProposalResource::getUrl('view', ['record' => $r()]))])
                            ->sendToDatabase($u);
                    }
                    Notification::make()->title('Trimisă la aprobare')->success()->send();
                }),
            Action::make('approve')->label('Aprobă')->icon('heroicon-o-check-circle')->color('success')
                ->visible(fn () => in_array($r()->status, ['draft', 'pending'], true) && auth()->user()->can('approve', $r()))
                ->modalHeading('Aprobă propunerea')
                ->modalDescription('Aprobarea permite echipei să trimită textul, manual, din propriul e-mail. Verificați baza legală pentru comunicarea comercială (GDPR, Legea 506/2004) și ca textul să nu promită prețuri, termene sau valori tehnice neconfirmate.')
                ->modalSubmitActionLabel('Aprobă')
                ->schema([
                    Checkbox::make('checked')->label('Am verificat valorile semnalate')->visible(fn () => (bool) $r()->flags)->accepted(fn () => (bool) $r()->flags),
                    Textarea::make('note')->label('Notă (opțional)')->rows(2)->maxLength(500),
                ])
                ->action(function (array $data) use ($r) {
                    $r()->forceFill(['status' => 'approved', 'approved_by' => auth()->id(), 'approved_at' => now(), 'review_note' => $data['note'] ?? null])->save();
                    $r()->prospect->log('proposal', 'Propunere aprobată de '.auth()->user()->name.'.', 'ok');
                    if ($r()->created_by && $r()->created_by !== auth()->id() && $r()->author) {
                        Notification::make()->title('Propunere aprobată: '.$r()->prospect->name)->success()
                            ->actions([Action::make('open')->label('Deschide')->url(ProspectProposalResource::getUrl('view', ['record' => $r()]))])
                            ->sendToDatabase($r()->author);
                    }
                    Notification::make()->title('Propunere aprobată')->success()->send();
                }),
            Action::make('reject')->label('Respinge')->icon('heroicon-o-x-circle')->color('danger')
                ->visible(fn () => in_array($r()->status, ['draft', 'pending'], true) && auth()->user()->can('approve', $r()))
                ->schema([Textarea::make('note')->label('Ce trebuie schimbat')->required()->rows(3)->maxLength(500)])
                ->action(function (array $data) use ($r) {
                    $r()->forceFill(['status' => 'rejected', 'review_note' => $data['note']])->save();
                    $r()->prospect->log('proposal', 'Propunere respinsă: '.$data['note'], 'warning');
                    if ($r()->author && $r()->created_by !== auth()->id()) {
                        Notification::make()->title('Propunere de refăcut: '.$r()->prospect->name)->body($data['note'])->warning()
                            ->actions([Action::make('open')->label('Deschide')->url(ProspectProposalResource::getUrl('view', ['record' => $r()]))])
                            ->sendToDatabase($r()->author);
                    }
                }),
            Action::make('copy')->label('Textul de trimis')->icon('heroicon-o-clipboard-document')->color('gray')
                ->visible(fn () => in_array($r()->status, ['approved', 'sent'], true))
                ->modalHeading('Textul aprobat')->modalSubmitAction(false)->modalCancelActionLabel('Închide')
                ->fillForm(fn () => ['text' => $r()->subject."\n\n".$r()->body])
                ->schema([Textarea::make('text')->hiddenLabel()->rows(18)->readOnly()->extraInputAttributes(['onfocus' => 'this.select()'])]),
            Action::make('mail')->label('Deschide în e-mail')->icon('heroicon-o-envelope')->color('gray')
                ->visible(fn () => $r()->status === 'approved' && filled($r()->prospect->email))
                ->url(fn () => 'mailto:'.$r()->prospect->email.'?subject='.rawurlencode($r()->subject).'&body='.rawurlencode($r()->body)),
            Action::make('sent')->label('Marchează trimisă')->icon('heroicon-o-check')->color('primary')
                ->visible(fn () => $r()->status === 'approved' && auth()->user()->can('markSent', $r()))
                ->modalDescription('Confirmă că ai trimis propunerea, din e-mailul tău. Dacă firma este în CRM, trimiterea apare și în istoricul ei de comunicări.')
                ->fillForm(fn () => ['at' => now()])
                ->schema([DateTimePicker::make('at')->label('Când')->required()->seconds(false)->timezone('Europe/Bucharest')->native(false)
                    // the limit is compared with the picker's local (Bucharest) value, so it is given in that time zone too
                    ->maxDate(fn () => now('Europe/Bucharest')->addMinutes(5)->format('Y-m-d H:i:s'))])
                ->action(function (array $data) use ($r) {
                    $r()->forceFill(['status' => 'sent', 'sent_by' => auth()->id(), 'sent_at' => $data['at']])->save();
                    $r()->prospect->log('proposal', 'Propunere trimisă manual de '.auth()->user()->name.'.', 'ok');
                    if ($r()->prospect->company_id) {
                        Communication::create(['channel' => 'email', 'direction' => 'out', 'occurred_at' => $data['at'], 'subject' => $r()->subject,
                            'summary' => 'Propunere de colaborare (aprobată, trimisă manual).', 'user_id' => auth()->id(), 'company_id' => $r()->prospect->company_id]);
                    }
                    Notification::make()->title('Marcată ca trimisă')->success()->send();
                }),
            EditAction::make()->label('Editează')->color('gray')
                ->after(function () use ($r) {
                    $r()->forceFill(['flags' => ProposalWriter::review($r()->subject."\n".$r()->body, $r()->prospect, $r()->locale)])->save();
                }),
            ActionGroup::make([DeleteAction::make()->label('Șterge')])->color('gray'),
        ];
    }
}
