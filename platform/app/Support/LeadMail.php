<?php

namespace App\Support;

use App\Jobs\SendLeadMail;
use App\Models\Lead;
use App\Models\Setting;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

/**
 * E-mails for a new request, sent after the response: the visitor never waits for SMTP, and a mail failure never
 * loses the lead — each message is tried once right away and, if SMTP fails, queued for automatic retries.
 */
class LeadMail
{
    public static function afterResponse(Lead $lead): void
    {
        dispatch(function () use ($lead) {
            $lead->refresh();
            $office = array_values(array_filter(array_map('trim', explode(',', (string) (Setting::get('leads', 'notify_emails') ?: Setting::get('company', 'email'))))));
            // one confirmation per address per day: the form cannot be used to send the company's e-mails to strangers
            $confirm = $lead->email && Cache::add('fp.lead-confirmation.'.hash('sha256', Str::lower($lead->email)), 1, now()->addDay());
            $jobs = array_filter(['notification' => $office, 'confirmation' => $confirm ? [$lead->email] : []]);
            foreach ($jobs as $kind => $to) {
                try {
                    Mail::to($to)->send(SendLeadMail::mailable($lead, $kind));
                } catch (\Throwable $e) {
                    report($e);
                    $lead->activities()->create(['type' => 'system', 'body' => SendLeadMail::label($kind).' nu a putut fi trimis acum ('
                        .Str::limit($e->getMessage(), 160).'); se reîncearcă automat.']);
                    SendLeadMail::dispatch($lead->id, $kind, $to)->delay(now()->addMinute());
                }
            }
        })->afterResponse();
    }
}
