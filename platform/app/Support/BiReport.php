<?php

namespace App\Support;

use App\Models\AiConversation;
use App\Models\AiMessage;
use App\Models\AiUsage;
use App\Models\Lead;
use App\Models\LeadActivity;
use App\Models\Opportunity;
use App\Models\Prospect;
use App\Models\ProspectCheck;
use App\Models\ProspectProposal;
use App\Models\SeoAudit;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Main dashboard (brief §31). Every figure is tagged:
 * - real: counted from what the platform recorded;
 * - estimate: entered by the team (opportunity values) or computed by fixed rules (weighted value, opportunity score,
 *   AI cost from list prices). The dashboard shows no predictions.
 */
class BiReport
{
    public const REACHED_QUALIFIED = ['qualifying', 'measurement', 'offer_prep', 'offer_sent', 'negotiation', 'contract', 'production', 'installation', 'completed'];

    public const REACHED_OFFER = ['offer_sent', 'negotiation', 'contract', 'production', 'installation', 'completed'];

    public CrmReport $crm;

    public function __construct(public CarbonImmutable $from, public CarbonImmutable $to)
    {
        $this->crm = new CrmReport($from, $to);
        $this->from = $this->crm->from;
        $this->to = $this->crm->to;
    }

    public static function forPeriod(string $key, ?string $from = null, ?string $to = null): self
    {
        return new self(...CrmReport::period($key, $from, $to));
    }

    protected function range(): array
    {
        return [$this->from->utc(), $this->to->utc()];
    }

    /** Requests and sales: what came in during the period and how far it got. */
    public function leads(): array
    {
        $l = $this->crm->leads;
        $k = $this->crm->kpis();
        $reached = LeadActivity::query()->where('type', 'status')->whereIn('lead_id', $l->pluck('id'))->get(['lead_id', 'meta'])
            ->groupBy('lead_id')->map(fn ($a) => $a->pluck('meta.to')->filter()->all());
        $got = fn (array $stages) => $l->filter(fn ($x) => in_array($x->status, $stages, true) || array_intersect($reached[$x->id] ?? [], $stages))->count();
        $openNow = Lead::whereIn('status', Lead::OPEN);

        return [
            'total' => ['Solicitări primite', $k['total'], 'real'],
            'new' => ['Încă necontactate', $l->where('status', 'new')->count(), 'real'],
            'qualified' => ['Calificate (au ajuns cel puțin în calificare)', $got(self::REACHED_QUALIFIED), 'real'],
            'offers' => ['Oferte transmise', $got(self::REACHED_OFFER), 'real'],
            'won' => ['Câștigate (contract semnat și după)', $k['won'], 'real'],
            'lost' => ['Pierdute', $k['lost'], 'real'],
            'conversion' => ['Rată de conversie', $k['conversion'] === null ? null : $k['conversion'].'%', 'real'],
            'response' => ['Timp de răspuns (mediana)', $k['response_median'] === null ? null : $k['response_median'].' ore', 'real'],
            'pipeline' => ['Valoarea solicitărilor în lucru (acum)', (float) (clone $openNow)->sum('estimated_value'), 'estimate', 'money'],
            'won_value' => ['Valoarea contractelor din perioadă', $k['won_value'], 'estimate', 'money'],
        ];
    }

    public function products(int $limit = 8): array
    {
        return array_slice($this->crm->byProduct(), 0, $limit);
    }

    public function counties(int $limit = 8): array
    {
        return array_slice(array_values(array_filter($this->crm->byCounty(), fn ($r) => ! str_starts_with((string) $r['key'], 'country:'))), 0, $limit);
    }

    public function countries(): array
    {
        $l = $this->crm->leads;
        $total = max(1, $l->count());

        return $l->groupBy(fn ($x) => $x->country ?: 'RO')->map(fn ($g, $c) => [
            'label' => $c === 'OTHER' ? 'Altă țară' : Configurator::countryName($c, 'ro'), 'count' => $g->count(),
            'won' => $g->whereIn('status', Lead::WON)->count(), 'share' => round($g->count() / $total * 100, 1),
        ])->sortByDesc('count')->values()->all();
    }

    /** Where the requests came from (UTM / referrer); total site traffic lives in Google Analytics. */
    public function sources(int $limit = 8): array
    {
        return array_slice($this->crm->bySource(), 0, $limit);
    }

    public function campaigns(int $limit = 8): array
    {
        $l = $this->crm->leads->filter(fn ($x) => filled($x->utm['utm_campaign'] ?? null));

        return $l->groupBy(fn ($x) => mb_substr((string) $x->utm['utm_campaign'], 0, 80))->map(fn ($g, $c) => [
            'label' => $c, 'source' => collect($g)->map(fn ($x) => trim(($x->utm['utm_source'] ?? '').' / '.($x->utm['utm_medium'] ?? ''), ' /'))->filter()->unique()->implode(', '),
            'count' => $g->count(), 'won' => $g->whereIn('status', Lead::WON)->count(),
        ])->sortByDesc('count')->take($limit)->values()->all();
    }

    public function ai(): array
    {
        $conv = AiConversation::whereBetween('created_at', $this->range());
        $n = (clone $conv)->count();
        $converted = (clone $conv)->whereNotNull('lead_id')->count();
        $msgs = AiMessage::whereBetween('created_at', $this->range());
        $usage = AiUsage::whereBetween('created_at', $this->range());

        return [
            'enabled' => ['Asistent pe site', AiSettings::assistantLive() ? 'pornit' : (AiSettings::configured() ? 'oprit' : 'neconfigurat'), 'real'],
            'conversations' => ['Conversații', $n, 'real'],
            'questions' => ['Întrebări ale vizitatorilor', (clone $msgs)->where('role', 'user')->count(), 'real'],
            'leads' => ['Solicitări trimise din asistent', $converted, 'real'],
            'rate' => ['Conversații care au devenit solicitări', $n ? round($converted / $n * 100, 1).'%' : null, 'real'],
            'handoff' => ['Cereri de discuție cu un consultant', (clone $conv)->where('status', 'handoff')->count(), 'real'],
            'blocked' => ['Răspunsuri oprite de verificări (cifre negăsite în surse)', (clone $msgs)->where('role', 'assistant')->where('flags', 'like', '%blocked_figures%')->count(), 'real'],
            'injection' => ['Tentative de manipulare semnalate', (clone $msgs)->where('role', 'user')->where('flags', 'like', '%injection_attempt%')->count(), 'real'],
            'errors' => ['Erori ale furnizorului AI', (clone $usage)->where('ok', false)->count(), 'real'],
            'cost' => ['Cost AI (toate funcțiile)', round((float) (clone $usage)->sum('cost'), 2), 'estimate', 'usd'],
        ];
    }

    public function b2b(): array
    {
        $range = $this->range();
        $b = $this->crm->b2b();

        return [
            'found' => ['Firme potențiale adăugate', Prospect::whereBetween('created_at', $range)->count(), 'real'],
            'open' => ['În analiză acum (de analizat + potrivite)', Prospect::open()->count(), 'real'],
            'high' => ['…dintre care cu relevanță ridicată', Prospect::open()->where('relevance', 'high')->count(), 'estimate'],
            'imported' => ['Importate în CRM', ProspectCheck::where('kind', 'crm')->whereBetween('created_at', $range)->count(), 'real'],
            'proposals' => ['Propuneri aprobate', ProspectProposal::whereBetween('approved_at', $range)->count(), 'real'],
            'sent' => ['Propuneri trimise (manual)', ProspectProposal::whereBetween('sent_at', $range)->count(), 'real'],
            'opps' => ['Oportunități B2B deschise (acum)', $b['open_count'], 'real'],
            'opps_value' => ['Valoarea lor', $b['open_value'], 'estimate', 'money'],
            'opps_weighted' => ['Valoare ponderată cu șansa de câștig', $b['open_weighted'], 'estimate', 'money'],
            'won' => ['Oportunități câștigate în perioadă', $b['won'], 'real'],
            'won_value' => ['Valoarea lor', $b['won_value'], 'estimate', 'money'],
        ];
    }

    /** Internal content-quality checks of the site (SEO Inspector): not Lighthouse, not Google rankings (brief §18). */
    public function seo(): array
    {
        $a = SeoAudit::query();
        $checked = (clone $a)->max('checked_at');

        return [
            'pages' => ['Pagini analizate', (clone $a)->count(), 'real'],
            'score' => ['Scor intern mediu', ($s = (clone $a)->avg('score')) === null ? null : (int) round($s).'/100', 'real'],
            'critical_pages' => ['Pagini cu probleme critice', (clone $a)->where('critical', '>', 0)->count(), 'real'],
            'critical' => ['Probleme critice', (int) (clone $a)->sum('critical'), 'real'],
            'warnings' => ['Probleme importante', (int) (clone $a)->sum('warnings'), 'real'],
            'checked' => ['Ultima analiză', $checked ? CarbonImmutable::parse($checked)->timezone('Europe/Bucharest')->format('d.m.Y H:i') : null, 'real'],
        ];
    }

    /** What is configured and what is working, said plainly (brief §34: no integration is called working without its key). */
    public function integrations(): array
    {
        $mail = config('mail.default');
        $beat = Cache::get('fp.scheduler.heartbeat');
        $queueFailed = Schema::hasTable('failed_jobs') ? DB::table('failed_jobs')->count() : 0;
        $queueStuck = Schema::hasTable('jobs') ? DB::table('jobs')->where('created_at', '<', now()->subMinutes(30)->getTimestamp())->count() : 0;
        $tracking = Tracking::ids();
        $anaf = ProspectCheck::where('kind', 'registry')->latest('id')->first();

        $row = fn (string $label, string $state, string $detail) => compact('label', 'state', 'detail');

        return [
            $row('E-mail (SMTP)', in_array($mail, ['log', 'array'], true) ? 'off' : 'set',
                in_array($mail, ['log', 'array'], true) ? 'E-mailurile se scriu doar în jurnal; nu pleacă. Completați datele SMTP în .env.' : 'Configurat ('.$mail.'). Trimiterea se confirmă cu un test din server.'),
            $row('Sarcini programate (cron)', $beat && CarbonImmutable::parse($beat)->gt(now()->subMinutes(15)) ? 'ok' : 'bad',
                $beat ? 'Ultima rulare: '.CarbonImmutable::parse($beat)->timezone('Europe/Bucharest')->format('d.m.Y H:i').'.' : 'Nu a rulat niciodată pe acest server: adăugați cron-ul din documentație.'),
            $row('Coada de e-mailuri', $queueFailed || $queueStuck ? 'bad' : 'ok',
                ($queueFailed ? $queueFailed.' sarcini eșuate. ' : '').($queueStuck ? $queueStuck.' sarcini așteaptă de peste 30 de minute.' : ($queueFailed ? '' : 'Fără sarcini eșuate sau blocate.'))),
            $row('Asistent AI', AiSettings::configured() ? (AiSettings::overBudget(cached: true) ? 'bad' : 'set') : 'off',
                AiSettings::configured() ? (config('ai.providers.'.AiSettings::provider().'.label').(AiSettings::overBudget(cached: true) ? ': bugetul lunar s-a epuizat.' : ': cheie salvată.')) : 'Lipsește cheia API: asistentul și propunerile asistate sunt oprite.'),
            $row('Google Places (prospectare)', AiSettings::placesKey() ? 'set' : 'off', AiSettings::placesKey() ? 'Cheie salvată.' : 'Lipsește cheia: căutarea automată de firme este oprită.'),
            $row('Registrul ANAF', $anaf ? ($anaf->result === 'error' ? 'bad' : 'ok') : 'set',
                $anaf ? 'Ultima verificare: '.$anaf->created_at->timezone('Europe/Bucharest')->format('d.m.Y H:i').($anaf->result === 'error' ? ' — eroare: '.$anaf->summary : '.') : 'Serviciu public, fără cheie. Nicio verificare încă.'),
            $row('Google Analytics 4 / Tag Manager', isset($tracking['ga4']) || isset($tracking['gtm']) ? 'set' : 'off',
                isset($tracking['ga4']) || isset($tracking['gtm']) ? 'ID salvat; datele se văd în contul Google.' : 'Neconfigurat.'),
            $row('Google Ads (conversii)', isset($tracking['ads']) ? 'set' : 'off', isset($tracking['ads']) ? 'ID de conversie salvat.' : 'Neconfigurat.'),
            $this->vitimRow($row),
            $row('Meta Pixel', isset($tracking['meta']) ? 'set' : 'off', isset($tracking['meta']) ? 'ID salvat.' : 'Neconfigurat.'),
        ];
    }

    /** The VITIM AI panel: off without the connection code; with it, what the last hourly signal got back. */
    protected function vitimRow(\Closure $row): array
    {
        if (! Vitim::connected()) {
            return $row('Panoul VITIM AI', 'off', 'Neconectat: lipsește codul de conectare (VITIM_CONNECTION_CODE în .env).');
        }
        $beat = Cache::get('fp.vitim.heartbeat');
        if (! is_array($beat)) {
            return $row('Panoul VITIM AI', 'set', 'Cod de conectare salvat; semnalul orar nu a plecat încă.');
        }
        $at = CarbonImmutable::parse($beat['at'])->timezone('Europe/Bucharest')->format('d.m.Y H:i');

        return $beat['ok']
            ? $row('Panoul VITIM AI', 'ok', 'Ultimul semnal primit de panou: '.$at.'.')
            : $row('Panoul VITIM AI', 'bad', 'Panoul nu a răspuns la semnalul din '.$at.'.');
    }

    public function backups(): array
    {
        $dir = storage_path('app/backups');
        $files = is_dir($dir) ? glob($dir.'/*.{zip,gz,sql}', GLOB_BRACE) ?: [] : [];
        $last = $files ? max(array_map('filemtime', $files)) : null;

        return [
            'state' => $last ? (now()->getTimestamp() - $last < 2 * 86400 ? 'ok' : 'bad') : 'off',
            'detail' => $last ? 'Ultima copie: '.CarbonImmutable::createFromTimestamp($last)->timezone('Europe/Bucharest')->format('d.m.Y H:i').' ('.count($files).' copii păstrate).'
                : 'Copiile de siguranță automate nu sunt încă configurate în platformă (urmează în etapa de securitate). Până atunci, folosiți backupul din cPanel.',
        ];
    }

    public function security(): array
    {
        $active = User::where('is_active', true)->get();
        $no2fa = $active->filter(fn (User $u) => ! $u->hasTwoFactor());
        $admins = $no2fa->filter(fn (User $u) => $u->hasAnyRole(['super-admin', 'admin']));
        $row = fn (string $label, string $state, string $detail) => compact('label', 'state', 'detail');

        return [
            $row('Mod de depanare (APP_DEBUG)', config('app.debug') ? 'bad' : 'ok', config('app.debug') ? 'Pornit: pe server trebuie oprit, afișează detalii tehnice vizitatorilor.' : 'Oprit.'),
            $row('Adresă HTTPS', str_starts_with((string) config('app.url'), 'https://') ? 'ok' : 'bad', 'APP_URL = '.config('app.url')),
            $row('Autentificare în doi pași', $admins->count() ? 'bad' : ($no2fa->count() ? 'set' : 'ok'),
                $active->count().' conturi active; '.$no2fa->count().' fără autentificare în doi pași'.($admins->count() ? ', dintre care '.$admins->count().' administratori.' : '.')),
            $row('Conturi nefolosite', ($idle = $active->filter(fn ($u) => ! $u->last_login_at || $u->last_login_at->lt(now()->subDays(90)))->count()) ? 'set' : 'ok',
                $idle ? $idle.' conturi active fără autentificare în ultimele 90 de zile.' : 'Toate conturile active au fost folosite recent.'),
        ];
    }

    public static function money($v, string $unit = 'money'): ?string
    {
        if ($v === null) {
            return null;
        }

        return $unit === 'usd' ? '$'.number_format((float) $v, 2, ',', '.') : number_format((float) $v, 0, ',', '.').' lei';
    }
}
