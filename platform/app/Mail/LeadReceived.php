<?php

namespace App\Mail;

use App\Models\Lead;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** Internal notification for the team (always in Romanian). Attachments stay private: the e-mail links to the CRM. */
class LeadReceived extends Mailable
{
    public function __construct(public Lead $lead) {}

    public function envelope(): Envelope
    {
        $kind = match ($this->lead->type) { 'quote' => 'Cerere de ofertă', 'configurator' => 'Proiect configurator', default => 'Mesaj contact' };

        return new Envelope(
            subject: "[Site] {$kind} {$this->lead->reference} — {$this->lead->name}".($this->lead->city ? ", {$this->lead->city}" : ''),
            replyTo: [new Address($this->lead->email, $this->lead->name)],
        );
    }

    public function content(): Content
    {
        return new Content(view: 'mail.lead-received', with: ['l' => $this->lead]);
    }
}
