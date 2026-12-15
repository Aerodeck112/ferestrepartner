<?php

namespace App\Mail;

use App\Models\ProspectProposal;
use App\Models\Setting;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Mail\Mailables\Headers;
use Illuminate\Support\Facades\URL;

/**
 * The approved collaboration proposal, to the firm's published address. Replies go to the company's address; every
 * message says where the address was found and carries a link (and a List-Unsubscribe header) to stop further messages.
 */
class ProspectProposalMail extends Mailable
{
    public function __construct(public ProspectProposal $proposal) {}

    public function envelope(): Envelope
    {
        $reply = Setting::get('company', 'email');

        return new Envelope(subject: $this->proposal->subject, replyTo: $reply ? [new Address($reply, Setting::get('company', 'brand') ?: 'Ferestre Partner')] : []);
    }

    public function headers(): Headers
    {
        return new Headers(text: ['List-Unsubscribe' => '<'.self::optOutUrl($this->proposal).'>']);
    }

    public function content(): Content
    {
        return new Content(view: 'mail.prospect-proposal', with: ['p' => $this->proposal, 'optOut' => self::optOutUrl($this->proposal),
            'en' => $this->proposal->locale !== 'ro']);
    }

    public static function optOutUrl(ProspectProposal $p): string
    {
        return URL::signedRoute('outreach.optout', ['e' => $p->to_email, 'd' => $p->prospect?->domain]);
    }
}
