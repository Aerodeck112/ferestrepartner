<?php

namespace App\Services\Prospecting;

use App\Mail\ProspectDigestMail;
use App\Models\Prospect;
use App\Models\ProspectDigest;
use App\Models\ProspectExclusion;
use App\Models\Setting;
use App\Support\Prospecting;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Automatic prospecting (brief §15): every few days, one county in turn. Search Google Places for partner firms, look for
 * each firm's e-mail on its own site, choose the best ones, draft a proposal for each and e-mail the suggestions to the
 * office. Nothing is sent to a firm here: each proposal waits for the administrator's "Sunt de acord" in that e-mail.
 */
class Outreach
{
    public const DEFAULT_RECIPIENT = 'parteneraluplast@yahoo.com';

    public const DEFAULT_CATEGORIES = ['builder', 'developer', 'architect', 'general_contractor'];

    /** "Pentru ... oferim": who the message speaks to, by partner category. */
    public const PLURAL = ['builder' => 'firmele de construcții', 'developer' => 'dezvoltatorii imobiliari', 'architect' => 'birourile de arhitectură',
        'design' => 'firmele de proiectare', 'general_contractor' => 'antreprenorii generali', 'renovation' => 'firmele de renovări',
        'distributor' => 'distribuitorii de materiale de construcții', 'industrial' => 'firmele de construcții industriale',
        'residential' => 'dezvoltatorii de ansambluri rezidențiale', 'hospitality' => 'hoteluri și pensiuni'];

    /** At most this many sites are read in one run, so a run stays short. */
    public const MAX_SITES = 25;

    public static function settings(): array
    {
        $g = fn ($k, $d = null) => Setting::get('prospecting', $k, $d);
        $cats = array_values(array_intersect((array) $g('auto_categories', self::DEFAULT_CATEGORIES), array_keys(Prospecting::CATEGORIES)));

        return [
            'enabled' => (bool) $g('auto_enabled', true),
            'recipients' => array_values(array_filter(array_map('trim', explode(',', (string) $g('auto_recipients', self::DEFAULT_RECIPIENT))))),
            'days' => max(1, min(30, (int) $g('auto_days', 3))),
            'count' => max(1, min(12, (int) $g('auto_count', 6))),
            'categories' => $cats ?: self::DEFAULT_CATEGORIES,
            'next_county' => $g('auto_next_county'),
            'last_run' => $g('auto_last_run'),
        ];
    }

    /** Counties in turn, alphabetically from Alba. */
    public static function counties(): array
    {
        return array_keys(Prospecting::counties());
    }

    public static function nextCounty(): ?string
    {
        $all = self::counties();
        $next = self::settings()['next_county'];

        return in_array($next, $all, true) ? $next : ($all[0] ?? null);
    }

    public static function installed(): bool
    {
        return Schema::hasTable('prospect_digests');
    }

    /** Time for the next run? (an hour of slack, so a daily check at the same hour does not slip a day) */
    public static function due(): bool
    {
        $s = self::settings();
        if (! $s['enabled'] || ! $s['recipients'] || ! self::installed()) {
            return false;
        }

        return blank($s['last_run']) || now()->subDays($s['days'])->addHour()->gte($s['last_run']);
    }

    public function run(?string $county = null): ProspectDigest
    {
        $s = self::settings();
        $rotating = $county === null;
        $county = $county ? Prospecting::county($county) : self::nextCounty();
        $digest = ProspectDigest::create(['county' => (string) $county, 'categories' => $s['categories'], 'recipients' => implode(', ', $s['recipients'])]);
        $errors = [];

        // 1. new firms from Google Places
        if (PlacesSearch::available()) {
            foreach ($s['categories'] as $cat) {
                $search = app(PlacesSearch::class)->run(['category' => $cat, 'country' => 'RO', 'county' => $county, 'radius' => 50, 'max' => 20]);
                $digest->requests += $search->requests;
                $digest->added += $search->added;
                if ($search->ok === false && $search->error) {
                    $errors[] = 'Google Places: '.$search->error;
                    break; // a key or quota problem will not go away for the next category
                }
            }
        } else {
            $errors[] = 'Lipsește cheia Google Places: s-au folosit doar firmele deja găsite în acest județ.';
        }

        // 2. the best firms of the county that we have not written to, with an e-mail from their own site
        $chosen = [];
        $candidates = Prospect::open()->where('country', 'RO')->where('county', $county)->whereNull('company_id')
            ->where(fn ($q) => $q->whereNull('business_status')->orWhere('business_status', 'OPERATIONAL'))
            ->whereDoesntHave('proposals', fn ($q) => $q->whereIn('status', ['pending', 'approved', 'sent']))
            ->where(fn ($q) => $q->whereNotNull('email')->orWhere(fn ($w) => $w->whereNotNull('website')->whereNull('email_checked_at')))
            ->orderByDesc('score')->orderBy('id')->limit(60)->get();
        $finder = app(EmailFinder::class);
        foreach ($candidates as $p) {
            if (count($chosen) >= $s['count']) {
                break;
            }
            if (blank($p->email)) {
                if ($digest->sites_checked >= self::MAX_SITES) {
                    continue;
                }
                $digest->sites_checked++;
                if ($finder->find($p)['email']) {
                    $digest->emails_found++;
                }
                $p->refresh();
            }
            if (filled($p->email) && ! ProspectExclusion::covers($p->source_ref, $p->domain, $p->email)) {
                $chosen[] = $p;
            }
        }

        // 3. a proposal for each, waiting for approval from the e-mail
        $ids = [];
        foreach ($chosen as $p) {
            $ids[] = $this->propose($p, $digest)->id;
        }
        $digest->proposal_ids = $ids;
        $digest->error = $errors ? Str::limit(implode(' ', $errors), 490) : null;
        $digest->save();

        // 4. the suggestion e-mail
        try {
            Mail::to($s['recipients'])->send(new ProspectDigestMail($digest));
            $digest->sent_at = now();
        } catch (\Throwable $e) {
            report($e);
            $digest->error = Str::limit(trim($digest->error.' E-mailul nu a putut fi trimis: '.$e->getMessage()), 490);
        }
        $digest->save();

        if ($rotating) {
            $all = self::counties();
            $i = array_search($county, $all, true);
            Setting::put('prospecting', 'auto_next_county', $all[$i === false ? 0 : ($i + 1) % max(1, count($all))] ?? null);
        }
        Setting::put('prospecting', 'auto_last_run', now()->toIso8601String());

        return $digest;
    }

    /** A proposal in Romanian, written by the AI assistant when configured, signed by the company (no placeholders). */
    public function propose(Prospect $p, ProspectDigest $digest)
    {
        $writer = app(ProposalWriter::class);
        try {
            $proposal = $writer->draft($p, 'ro', '', ProposalWriter::aiAvailable());
        } catch (\Throwable $e) {
            report($e);
            $proposal = $writer->draft($p, 'ro', '', false);
        }
        $brand = Setting::get('company', 'brand') ?: 'Ferestre Partner';
        $body = str_replace('[Nume, funcție]', 'Echipa '.$brand, $proposal->body);
        if (! $proposal->ai_assisted) {
            $body = self::template($p);
        }
        $proposal->forceFill(['body' => $body, 'flags' => ProposalWriter::review($proposal->subject."\n".$body, $p),
            'digest_id' => $digest->id, 'to_email' => $p->email])->save();
        $proposal->forceFill(['status' => 'pending'])->save();

        return $proposal;
    }

    /** A complete first message with only the company's own facts, for when the AI assistant is not configured. */
    public static function template(Prospect $p): string
    {
        $c = fn ($k) => Setting::get('company', $k);
        $brand = $c('brand') ?: 'Ferestre Partner';
        $since = $c('founded');
        $sign = implode("\n", array_filter(['Echipa '.$brand, $c('legal_name'), $c('phone'), $c('email')]));

        return implode("\n\n", [
            'Bună ziua,',
            'Vă scriem din partea '.$brand.($c('city') ? ', firmă din '.$c('city') : '').' care produce, livrează și montează tâmplărie din PVC și aluminiu'.($since ? ' din '.$since : '').'.',
            'Pentru '.(self::PLURAL[$p->category] ?? 'firmele din construcții').' oferim consultanță tehnică pe proiect, sisteme din aluminiu pentru vitraje mari și execuție pentru clădiri rezidențiale, comerciale și industriale.',
            'V-ar fi util un scurt apel sau o întâlnire în care să vă prezentăm sistemele cu care lucrăm și modul nostru de lucru pe șantier? Ne puteți vizita și în showroom.',
            "Cu stimă,\n".$sign,
        ]);
    }

    /** Text an approver must still fill in, e.g. "[completați]". */
    public static function placeholders(string $text): array
    {
        preg_match_all('~\[[^\]\n]{2,60}\]~u', $text, $m);

        return array_values(array_unique($m[0]));
    }
}
