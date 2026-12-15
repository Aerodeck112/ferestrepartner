<?php

namespace App\Mail;

use App\Models\JobApplication;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** For the office: a new application from the "Carieră" page. The CV stays private: the e-mail links to the panel. */
class JobApplicationReceived extends Mailable
{
    public function __construct(public JobApplication $application) {}

    public function envelope(): Envelope
    {
        $a = $this->application;

        return new Envelope(subject: '[Carieră] '.$a->name.' — '.$a->position, replyTo: $a->email ? [new Address($a->email, $a->name)] : []);
    }

    public function content(): Content
    {
        return new Content(view: 'mail.job-application', with: ['a' => $this->application,
            'url' => \App\Filament\Resources\JobApplications\JobApplicationResource::getUrl('view', ['record' => $this->application], panel: 'admin')]);
    }
}
