<?php

namespace App\Jobs;

use App\Mail\LeadConfirmation;
use App\Mail\LeadReceived;
use App\Models\Lead;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

/**
 * Retry of a lead e-mail that could not be sent right away (brief §12: "reluarea trimiterilor SMTP eșuate").
 * The request is already saved; this only delivers the notification / confirmation.
 * 6 attempts over ~7 hours; the outcome is written in the request's history.
 */
class SendLeadMail implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 6;

    public function __construct(public int $leadId, public string $kind, public array $to) {}

    public function backoff(): array
    {
        return [60, 300, 900, 3600, 3 * 3600];
    }

    public function handle(): void
    {
        $lead = Lead::find($this->leadId);
        if (! $lead) {
            return; // erased in the meantime (GDPR)
        }
        Mail::to($this->to)->send(self::mailable($lead, $this->kind));
        $lead->activities()->create(['type' => 'system', 'body' => self::label($this->kind).' trimis la reîncercarea '.$this->attempts().'.']);
    }

    public function failed(?\Throwable $e): void
    {
        Lead::find($this->leadId)?->activities()->create(['type' => 'system',
            'body' => self::label($this->kind).' NU a putut fi trimis după '.$this->tries.' încercări: '.Str::limit((string) $e?->getMessage(), 200).' Verifică setările SMTP.']);
    }

    public static function mailable(Lead $lead, string $kind)
    {
        return $kind === 'confirmation' ? new LeadConfirmation($lead) : new LeadReceived($lead);
    }

    public static function label(string $kind): string
    {
        return $kind === 'confirmation' ? 'E-mailul de confirmare către client' : 'E-mailul de notificare către birou';
    }
}
