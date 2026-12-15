<?php

namespace App\Jobs;

use App\Mail\ProspectProposalMail;
use App\Models\ProspectExclusion;
use App\Models\ProspectProposal;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

/**
 * Sends one proposal that the administrator approved, to the firm's published address. Afterwards the firm is remembered,
 * so that the automatic search never proposes it again. 5 attempts over ~4 hours if the mail server refuses.
 */
class SendProspectProposal implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 5;

    public function __construct(public int $proposalId) {}

    public function backoff(): array
    {
        return [60, 300, 900, 3600];
    }

    public function handle(): void
    {
        $p = ProspectProposal::with('prospect')->find($this->proposalId);
        if (! $p || $p->status !== 'approved' || blank($p->to_email) || ! $p->prospect) {
            return; // changed, deleted or already sent in the meantime
        }
        $f = $p->prospect;
        if (ProspectExclusion::where('email', $p->to_email)->orWhere(fn ($q) => $q->whereNotNull('domain')->where('domain', $f->domain))
            ->where('reason', 'like', 'A cerut%')->exists()) {
            $p->forceFill(['status' => 'rejected', 'review_note' => 'Firma a cerut să nu mai fie contactată; mesajul nu a fost trimis.'])->save();

            return;
        }
        Mail::to($p->to_email)->send(new ProspectProposalMail($p));
        $p->forceFill(['status' => 'sent', 'sent_at' => now(), 'send_error' => null])->save();
        $f->log('proposal', 'Propunerea „'.$p->subject.'” a fost trimisă la '.$p->to_email
            .($p->approved_via === 'email' ? ', după aprobarea din e-mailul cu sugestii ('.$p->approved_email.').' : '.'), 'ok', ['proposal_id' => $p->id]);
        if ($f->status === 'new') {
            $f->forceFill(['status' => 'qualified'])->save();
        }
        ProspectExclusion::remember($f, 'Contactată prin e-mail pe '.now()->format('d.m.Y'));
    }

    public function failed(?\Throwable $e): void
    {
        $p = ProspectProposal::with('prospect')->find($this->proposalId);
        $p?->forceFill(['send_error' => Str::limit('Nu a putut fi trimis: '.$e?->getMessage(), 490)])->save();
        $p?->prospect?->log('proposal', 'Propunerea NU a putut fi trimisă la '.$p->to_email.' după '.$this->tries.' încercări. Verifică setările SMTP.', 'error');
    }
}
