<?php

namespace App\Http\Controllers;

use App\Mail\LeadConfirmation;
use App\Mail\LeadReceived;
use App\Models\Lead;
use App\Models\Setting;
use App\Support\Configurator;
use App\Support\Locales;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Receives the Contact and "Solicită ofertă" forms → CRM lead + e-mails.
 * Anti-spam without third-party captchas (GDPR-friendly): honeypot field, signed render time (min. 3 s), rate limit per IP hash.
 * Works without JavaScript (POST → redirect with flash); with JS the same endpoint answers JSON.
 */
class LeadController extends Controller
{
    public const FILE_MIMES = ['jpg', 'jpeg', 'png', 'webp', 'pdf', 'doc', 'docx', 'xls', 'xlsx'];

    public static function formToken(): string
    {
        return Crypt::encryptString((string) time());
    }

    public function store(Request $request, string $type)
    {
        try {
            return $this->handle($request, $type);
        } catch (ValidationException $e) {
            throw $request->expectsJson() ? $e : $e->redirectTo(url()->previous().'#formular');
        }
    }

    protected function handle(Request $request, string $type)
    {
        abort_unless(in_array($type, ['contact', 'quote', 'configurator'], true), 404);
        $locale = in_array($request->input('locale'), Locales::activeCodes(), true) ? $request->input('locale') : Locales::default();
        app()->setLocale($locale);

        $ipHash = hash_hmac('sha256', (string) $request->ip(), config('app.key'));

        // honeypot: bots fill every field; answer "success" so they learn nothing
        if (filled($request->input('website'))) {
            return $this->done($request, $type);
        }
        $this->checkTiming($request);

        $key = 'lead:'.$ipHash;
        if (RateLimiter::tooManyAttempts($key, 5)) {
            throw ValidationException::withMessages(['form' => __('forms.errors.throttle')]);
        }
        RateLimiter::hit($key, 600);

        $data = $this->validate($request, $type);
        $items = null;
        if ($type === 'configurator') {
            [$items, $itemErrors] = Configurator::normalize($request->input('items'), $locale);
            if ($itemErrors) {
                throw ValidationException::withMessages(['items' => $itemErrors]);
            }
        }

        // the same request sent twice (double click, back + resend): keep one lead, answer success
        $fingerprint = hash('sha256', implode('|', [$type, Str::lower($data['email']), json_encode($items ?? $data['products'] ?? null),
            trim((string) ($data['message'] ?? $data['details'] ?? ''))]));
        if ($dupe = Lead::where('fingerprint', $fingerprint)->where('created_at', '>=', now()->subMinutes(30))->first()) {
            return $this->done($request, $type, $dupe);
        }

        $lead = DB::transaction(function () use ($request, $type, $data, $locale, $ipHash, $items, $fingerprint) {
            $lead = Lead::create([
                'type' => $type, 'status' => 'new', 'locale' => $locale,
                'fingerprint' => $fingerprint, 'items' => $items, 'client_type' => $data['client_type'] ?? null,
                'country' => $data['country'] ?? null, 'timeline' => $data['timeline'] ?? null,
                'name' => $data['name'], 'email' => Str::lower($data['email']), 'phone' => $data['phone'] ?? null,
                'company' => $data['company'] ?? null, 'preferred_contact' => $data['preferred_contact'] ?? null,
                'subject' => $data['subject'] ?? null,
                'message' => $type === 'contact' ? $data['message'] : ($data['details'] ?? null),
                'products' => $data['products'] ?? null, 'services' => $data['services'] ?? null,
                'project_type' => $data['project_type'] ?? null, 'openings' => $data['openings'] ?? null,
                'city' => $data['city'] ?? null, 'county' => $data['county'] ?? null,
                'project_stage' => $data['project_stage'] ?? null, 'budget' => $data['budget'] ?? null,
                'dimensions' => isset($data['dimensions']) ? trim(strip_tags($data['dimensions'])) ?: null : null,
                'source_page' => Str::limit((string) $request->input('source_page', $request->headers->get('referer')), 490, ''),
                'referrer' => Str::limit((string) $request->input('ref'), 490, '') ?: null,
                'utm' => array_filter($request->only(['utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content', 'gclid', 'fbclid'])) ?: null,
                'ip_hash' => $ipHash, 'user_agent' => Str::limit((string) $request->userAgent(), 250, ''),
                'consent_at' => now(),
                'consent_text' => strip_tags(__('forms.privacy_'.($type === 'contact' ? 'contact' : 'quote'), ['link' => __('forms.privacy_link')])),
                // optional, separate marketing consent: stored only when given, with the exact wording shown
                'marketing_consent_at' => ! empty($data['marketing']) ? now() : null,
                'marketing_consent_text' => ! empty($data['marketing']) ? strip_tags(__('forms.marketing')) : null,
            ]);
            foreach ($request->file('attachments', []) as $file) {
                $this->storeFile($lead, $file);
            }
            if ($request->file('attachments')) {
                $lead->save(); // the score counts attached plans
            }
            $lead->activities()->create(['type' => 'system', 'body' => $type === 'configurator'
                ? 'Proiect primit prin configuratorul de pe site ('.count($items).' elemente).' : 'Solicitare primită prin formularul de pe site.']);

            return $lead;
        });

        // e-mails after the response: the visitor never waits for SMTP, and a mail failure never loses the lead —
        // each message is tried once right away and, if SMTP fails, queued for automatic retries (SendLeadMail)
        dispatch(function () use ($lead) {
            $lead->refresh();
            $office = array_values(array_filter(array_map('trim', explode(',', (string) (Setting::get('leads', 'notify_emails') ?: Setting::get('company', 'email'))))));
            $jobs = array_filter(['notification' => $office, 'confirmation' => [$lead->email]]);
            foreach ($jobs as $kind => $to) {
                try {
                    Mail::to($to)->send(\App\Jobs\SendLeadMail::mailable($lead, $kind));
                } catch (\Throwable $e) {
                    report($e);
                    $lead->activities()->create(['type' => 'system', 'body' => \App\Jobs\SendLeadMail::label($kind).' nu a putut fi trimis acum ('
                        .Str::limit($e->getMessage(), 160).'); se reîncearcă automat.']);
                    \App\Jobs\SendLeadMail::dispatch($lead->id, $kind, $to)->delay(now()->addMinute());
                }
            }
        })->afterResponse();

        return $this->done($request, $type, $lead);
    }

    protected function checkTiming(Request $request): void
    {
        try {
            $rendered = (int) Crypt::decryptString((string) $request->input('ts'));
        } catch (\Throwable) {
            $rendered = 0;
        }
        $age = time() - $rendered;
        if ($rendered === 0 || $age < 3 || $age > 86400 * 2) {
            throw ValidationException::withMessages(['form' => __('forms.too_fast')]);
        }
    }

    protected function validate(Request $request, string $type): array
    {
        $f = fn (string $k) => __('forms.'.$k);
        $rules = [
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email:rfc', 'max:190'],
            'phone' => [$type === 'quote' ? 'required' : 'nullable', 'string', 'max:40', 'regex:/^[0-9+().\/\s-]{6,}$/'],
            'privacy' => ['accepted'],
            'marketing' => ['nullable', 'boolean'],
        ];
        $project = [ // brief §12: project stage, timeline, indicative budget (quote + configurator)
            'client_type' => ['nullable', Rule::in(config('configurator.client_types'))],
            'country' => ['nullable', Rule::in(config('configurator.countries'))],
            'timeline' => ['nullable', Rule::in(config('configurator.timelines'))],
            'project_stage' => ['nullable', Rule::in(Lead::PROJECT_STAGES)],
            'budget' => ['nullable', Rule::in(Lead::BUDGETS)],
        ];
        if ($type === 'contact') {
            $rules += [
                'subject' => ['nullable', Rule::in(Lead::SUBJECTS)],
                'message' => ['required', 'string', 'max:5000'],
            ];
        } elseif ($type === 'configurator') {
            $rules += $project + [
                'project_type' => ['required', Rule::in(Lead::PROJECT_TYPES)],
                'city' => ['required', 'string', 'max:120'],
                'county' => ['nullable', 'string', 'max:120'],
                'services' => ['nullable', 'array'], 'services.*' => [Rule::in(Lead::SERVICES)],
                'details' => ['nullable', 'string', 'max:5000'],
                'company' => ['nullable', 'string', 'max:160'],
                'preferred_contact' => ['nullable', Rule::in(Lead::CONTACT_METHODS)],
                'attachments' => ['nullable', 'array', 'max:10'],
                'attachments.*' => ['file', 'max:8192', 'mimes:'.implode(',', self::FILE_MIMES)],
            ];
        } else {
            $rules += $project + [
                'products' => ['required', 'array', 'min:1'], 'products.*' => [Rule::in(Lead::PRODUCTS)],
                'project_type' => ['required', Rule::in(Lead::PROJECT_TYPES)],
                'openings' => ['nullable', 'integer', 'min:1', 'max:5000'],
                'dimensions' => ['nullable', 'string', 'max:2000'],
                'city' => ['required', 'string', 'max:120'],
                'county' => ['nullable', 'string', 'max:120'],
                'services' => ['nullable', 'array'], 'services.*' => [Rule::in(Lead::SERVICES)],
                'details' => ['nullable', 'string', 'max:5000'],
                'company' => ['nullable', 'string', 'max:160'],
                'preferred_contact' => ['nullable', Rule::in(Lead::CONTACT_METHODS)],
                'attachments' => ['nullable', 'array', 'max:5'],
                'attachments.*' => ['file', 'max:8192', 'mimes:'.implode(',', self::FILE_MIMES)],
            ];
        }
        $names = ['name' => $f('name'), 'email' => $f('email'), 'phone' => $f('phone'), 'message' => $f('message'),
            'project_type' => $f('project_type'), 'city' => $f('city'), 'county' => $f('county'), 'openings' => $f('openings'),
            'details' => $f('details'), 'company' => $f('company'), 'subject' => $f('subject'),
            'client_type' => __('configurator.client_type'), 'country' => __('configurator.country'), 'timeline' => __('configurator.timeline'),
            'project_stage' => $f('project_stage'), 'budget' => $f('budget'), 'dimensions' => $f('dimensions')];
        $messages = [
            'required' => __('forms.errors.required'), 'accepted' => __('forms.errors.privacy'),
            'email' => __('forms.errors.email'), 'phone.regex' => __('forms.errors.phone'),
            'max' => __('forms.errors.too_long'), 'in' => __('forms.errors.invalid'), 'integer' => __('forms.errors.invalid'),
            'min' => __('forms.errors.invalid'), 'boolean' => __('forms.errors.invalid'), 'products.required' => __('forms.errors.products'), 'products.min' => __('forms.errors.products'),
            'attachments.max' => $type === 'configurator' ? __('forms.errors.files_max_n', ['n' => 10]) : __('forms.errors.files_max'),
        ];
        $v = Validator::make($request->all(), $rules, $messages);
        $v->setAttributeNames($names);
        // per-file messages carry the file name
        foreach ($request->file('attachments', []) as $i => $file) {
            if ($file instanceof UploadedFile) {
                $v->setCustomMessages([
                    "attachments.$i.mimes" => __('forms.errors.file_type', ['file' => $file->getClientOriginalName()]),
                    "attachments.$i.max" => __('forms.errors.file_size', ['file' => $file->getClientOriginalName()]),
                    "attachments.$i.file" => __('forms.errors.file_type', ['file' => $file->getClientOriginalName()]),
                ]);
            }
        }
        try { // our messages use ":field" (display name of the field)
            $data = $v->validate();
        } catch (ValidationException $e) {
            $errors = collect($e->errors())->map(fn ($msgs, $field) => array_map(
                fn ($m) => str_replace(':field', $names[explode('.', $field)[0]] ?? $field, $m), $msgs))->all();
            throw ValidationException::withMessages($errors);
        }

        return $data;
    }

    protected function storeFile(Lead $lead, UploadedFile $file): void
    {
        $ext = strtolower($file->guessExtension() ?: $file->getClientOriginalExtension());
        $path = $file->storeAs('leads/'.now()->format('Y/m'), Str::uuid().'.'.$ext, 'private');
        $lead->files()->create([
            'disk' => 'private', 'path' => $path, 'original_name' => Str::limit($file->getClientOriginalName(), 180, ''),
            'mime' => $file->getMimeType() ?: 'application/octet-stream', 'size' => $file->getSize(),
        ]);
    }

    protected function done(Request $request, string $type, ?Lead $lead = null)
    {
        if ($request->expectsJson()) {
            return response()->json(['ok' => true, 'type' => $type, 'reference' => $lead?->refresh()->reference]);
        }

        return redirect()->to(url()->previous().'#formular')->with('lead_sent', $type)->with('lead_ref', $lead?->refresh()->reference);
    }
}
