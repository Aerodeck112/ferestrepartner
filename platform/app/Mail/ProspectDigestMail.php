<?php

namespace App\Mail;

use App\Models\ProspectDigest;
use App\Models\ProspectProposal;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Support\Facades\URL;

/** The suggestions of one automatic run, for the office: each firm with its proposal and a "Sunt de acord" button. */
class ProspectDigestMail extends Mailable
{
    public const LINK_DAYS = 14;

    public function __construct(public ProspectDigest $digest) {}

    public function envelope(): Envelope
    {
        $n = count($this->digest->proposal_ids ?? []);

        return new Envelope(subject: '[Prospectare] '.($n ? $n.' firme sugerate' : 'Nicio firmă nouă').' — județul '.$this->digest->county
            .' ('.$this->digest->created_at->format('d.m.Y').')');
    }

    public function content(): Content
    {
        $proposals = ProspectProposal::with('prospect')->whereIn('id', $this->digest->proposal_ids ?? [])->get()
            ->sortBy(fn ($p) => array_search($p->id, $this->digest->proposal_ids, true))->values();

        return new Content(view: 'mail.prospect-digest', with: [
            'd' => $this->digest,
            'items' => $proposals->map(fn (ProspectProposal $p) => [
                'p' => $p,
                'review' => self::reviewUrl($p),
                'panel' => \App\Filament\Resources\Prospects\ProspectResource::getUrl('view', ['record' => $p->prospect_id], panel: 'admin'),
            ])->all(),
        ]);
    }

    public static function reviewUrl(ProspectProposal $p): string
    {
        return URL::temporarySignedRoute('outreach.review', now()->addDays(self::LINK_DAYS), ['proposal' => $p->id]);
    }
}
