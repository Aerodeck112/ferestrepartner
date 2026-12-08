<?php

namespace App\Support;

use App\Models\Company;
use App\Models\Contact;
use App\Models\Lead;
use Illuminate\Support\Str;

/**
 * Links each request to a contact (same e-mail, else same phone) and, when a firm name was given, to a company (same
 * normalised name). Only empty fields of an existing contact are completed: the team's edits are never overwritten.
 */
class CrmLink
{
    /** Legal-form words ignored when comparing firm names ("Delta Construct S.R.L." = "delta construct"). */
    private const LEGAL = ['srl', 'sa', 'srld', 'snc', 'scs', 'pfa', 'ii', 'if', 'ltd', 'gmbh', 'kft', 'bt', 'zrt', 'sarl', 'sas', 'eood', 'ood', 'spa', 'bv', 'llc', 'inc'];

    public static function companyKey(?string $name): string
    {
        $s = Str::lower(Str::ascii((string) $name));
        $s = preg_replace('/\b([a-z])\.(?=[a-z]\.)/', '$1', $s);       // s.r.l. → srl.
        $s = preg_replace('/[^a-z0-9]+/', ' ', str_replace('.', '', $s));
        $words = array_filter(explode(' ', $s), fn ($w) => $w !== '' && ! in_array($w, self::LEGAL, true));

        return Str::limit(implode(' ', $words), 190, '');
    }

    /** Digits in national form: +40 744 000 111 / 0040744000111 / 0744 000 111 → 0744000111. Null when too short. */
    public static function phoneKey(?string $phone): ?string
    {
        $d = preg_replace('/\D/', '', (string) $phone);
        if (str_starts_with($d, '0040')) {
            $d = '0'.substr($d, 4);
        } elseif (str_starts_with($d, '40') && strlen($d) === 11) {
            $d = '0'.substr($d, 2);
        } elseif (str_starts_with($d, '00')) {
            $d = '+'.substr($d, 2);
        }

        return strlen(ltrim($d, '+')) >= 9 ? substr($d, 0, 20) : null;
    }

    public static function lead(Lead $lead): void
    {
        if ($lead->contact_id || $lead->status === 'spam') {
            return;
        }
        $contact = self::findContact($lead->email, $lead->phone);
        if ($contact) {
            foreach (['phone', 'email', 'client_type', 'city', 'county', 'country', 'preferred_contact'] as $f) {
                if (blank($contact->$f) && filled($lead->$f)) {
                    $contact->$f = $lead->$f;
                }
            }
        } else {
            $contact = new Contact($lead->only(['name', 'email', 'phone', 'client_type', 'city', 'county', 'country', 'locale', 'preferred_contact']));
        }
        // the newest consent wins (the wording shown at that moment is kept with it)
        if ($lead->marketing_consent_at && (! $contact->marketing_consent_at || $contact->marketing_consent_at->lt($lead->marketing_consent_at))) {
            $contact->marketing_consent_at = $lead->marketing_consent_at;
            $contact->marketing_consent_text = $lead->marketing_consent_text;
        }
        $contact->assigned_to ??= $lead->assigned_to;

        $company = filled($lead->company) ? self::findOrCreateCompany($lead->company, $lead) : $contact->company;
        if ($company && ! $contact->company_id) {
            $contact->company_id = $company->id;
        }
        $contact->save();

        $lead->forceFill([
            'contact_id' => $contact->id,
            'company_id' => $company?->id,
            // a returning client goes to the person who already knows them
            'assigned_to' => $lead->assigned_to ?? $contact->assigned_to,
        ])->saveQuietly();
    }

    public static function findContact(?string $email, ?string $phone): ?Contact
    {
        $email = filled($email) ? mb_strtolower(trim($email)) : null;
        if ($email && ($c = Contact::where('email', $email)->oldest('id')->first())) {
            return $c;
        }
        $key = self::phoneKey($phone);

        return $key ? Contact::where('phone_key', $key)->oldest('id')->first() : null;
    }

    public static function findOrCreateCompany(string $name, ?Lead $lead = null): Company
    {
        $key = self::companyKey($name);
        $found = $key !== '' ? Company::where('name_key', $key)->oldest('id')->first() : null;
        if ($found) {
            return $found;
        }
        $kind = $lead && in_array($lead->client_type, array_keys(Company::KINDS), true) ? $lead->client_type : 'company';

        return Company::create(['name' => trim($name), 'kind' => $kind, 'assigned_to' => $lead?->assigned_to]
            + ($lead ? $lead->only(['city', 'county', 'country']) : []));
    }

    /** A request marked as spam should not leave a contact behind (nor keep its data longer than the spam itself). */
    public static function detachSpam(Lead $lead): void
    {
        $contact = $lead->contact;
        $lead->forceFill(['contact_id' => null, 'company_id' => null])->saveQuietly();
        if ($contact && $contact->isOrphan() && ! $contact->communications()->exists()) {
            $contact->forceDelete();
        }
    }
}
