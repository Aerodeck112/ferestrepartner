<?php

namespace App\Mail;

use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** One e-mail per person per alert run: due tasks, uncontacted requests, offers without an answer. */
class CrmAlerts extends Mailable implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    public array $backoff = [60, 300, 900, 3600];

    /** @param array{tasks:array,uncontacted:array,offers:array} $groups (plain rows, so the queued job stays small) */
    public function __construct(public User $user, public array $groups) {}

    public function envelope(): Envelope
    {
        $n = array_sum(array_map('count', $this->groups));

        return new Envelope(subject: '[CRM] '.($n === 1 ? 'Un lucru necesită' : "$n lucruri necesită").' atenția ta');
    }

    public function content(): Content
    {
        return new Content(view: 'mail.crm-alerts', with: ['u' => $this->user, 'g' => $this->groups]);
    }
}
