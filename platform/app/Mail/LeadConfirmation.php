<?php

namespace App\Mail;

use App\Models\Lead;
use App\Models\Setting;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** Confirmation for the visitor, in the language of the page they used. */
class LeadConfirmation extends Mailable
{
    public function __construct(public Lead $lead)
    {
        $this->locale($lead->locale);
    }

    public function envelope(): Envelope
    {
        $office = Setting::get('company', 'email');

        return new Envelope(
            subject: __($this->lead->type === 'quote' ? 'forms.mail.confirm_quote_subject' : 'forms.mail.confirm_subject', [], $this->lead->locale),
            replyTo: $office ? [new Address($office, 'Ferestre Partner')] : [],
        );
    }

    public function content(): Content
    {
        return new Content(view: 'mail.lead-confirmation', with: ['l' => $this->lead]);
    }
}
