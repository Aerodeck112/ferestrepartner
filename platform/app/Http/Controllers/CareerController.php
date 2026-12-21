<?php

namespace App\Http\Controllers;

use App\Mail\JobApplicationReceived;
use App\Models\JobApplication;
use App\Models\Page;
use App\Models\Setting;
use App\Support\HumanCheck;
use App\Support\Locales;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Applications from the "Carieră" page: saved apart from customer requests, the office gets an e-mail. */
class CareerController extends Controller
{
    public const CONSENT = 'Sunt de acord ca PARTNER ALU PLAST SRL să folosească datele trimise (și CV-ul, dacă îl atașez) doar pentru această recrutare. Datele se șterg după 12 luni.';

    public function apply(Request $request)
    {
        try {
            return $this->handle($request);
        } catch (ValidationException $e) {
            throw $e->redirectTo(url()->previous().'#aplica');
        }
    }

    protected function handle(Request $request)
    {
        app()->setLocale(Locales::default());
        $back = url()->previous().'#aplica';
        if (filled($request->input('website'))) {           // honeypot: answer "sent" so bots learn nothing
            return $this->done($request, $back);
        }
        try {
            $age = time() - (int) Crypt::decryptString((string) $request->input('ts'));
        } catch (\Throwable) {
            $age = -1;
        }
        if ($age < 3 || $age > 86400 * 2) {
            throw ValidationException::withMessages(['form' => 'Formularul a expirat sau a fost trimis prea repede. Reîncarcă pagina și încearcă din nou.']);
        }
        $ipHash = hash_hmac('sha256', (string) $request->ip(), config('app.key'));
        if (RateLimiter::tooManyAttempts('job:'.$ipHash, 3)) {
            throw ValidationException::withMessages(['form' => 'Ai trimis deja câteva aplicări. Încearcă din nou peste câteva minute sau sună-ne.']);
        }
        RateLimiter::hit('job:'.$ipHash, 600);

        $data = $request->validate([
            'name' => ['required', 'string', 'min:3', 'max:120'],
            'phone' => ['required', 'string', 'max:40', 'regex:/^[0-9+().\/\s-]{6,}$/'],
            'email' => ['nullable', 'email:rfc', 'max:160'],
            'city' => ['nullable', 'string', 'max:96'],
            'experience' => ['required', Rule::in(array_keys(JobApplication::EXPERIENCE))],
            'message' => ['nullable', 'string', 'max:3000'],
            'cv' => ['nullable', 'file', 'max:5120', 'mimes:pdf,doc,docx,jpg,jpeg,png'],
            'privacy' => ['accepted'],
        ], [
            'name.required' => 'Scrie-ne numele tău.', 'phone.required' => 'Lasă-ne un număr de telefon, ca să te putem suna.',
            'phone.regex' => 'Numărul de telefon nu pare corect.', 'email.email' => 'Adresa de e-mail nu pare corectă.',
            'experience.required' => 'Alege experiența ta.', 'cv.max' => 'CV-ul poate avea cel mult 5 MB.',
            'cv.mimes' => 'CV-ul poate fi PDF, Word sau o poză (JPG, PNG).', 'privacy.accepted' => 'Avem nevoie de acordul tău ca să folosim datele pentru recrutare.',
        ]);

        if (! HumanCheck::passes($request)) {    // last, once the rest is right: one message per solved check
            throw ValidationException::withMessages(['captcha' => __('forms.human.error')]);
        }

        $page = Page::where('template', 'careers')->with('translations')->first();
        $position = Str::limit(collect($page?->translation('ro')?->blocks ?? [])->firstWhere('type', 'heading')['text'] ?? 'Candidatură', 190, '');
        $app = JobApplication::create([
            'position' => $position, 'name' => trim($data['name']), 'phone' => trim($data['phone']), 'email' => filled($data['email'] ?? null) ? mb_strtolower(trim($data['email'])) : null,
            'city' => $data['city'] ?? null, 'experience' => $data['experience'], 'message' => $data['message'] ?? null,
            'consent_text' => self::CONSENT, 'locale' => app()->getLocale(), 'ip_hash' => $ipHash,
        ]);
        if ($file = $request->file('cv')) {
            $ext = strtolower($file->guessExtension() ?: $file->getClientOriginalExtension());
            $app->update(['cv_path' => $file->storeAs('cv/'.now()->format('Y/m'), Str::uuid().'.'.$ext, 'private'),
                'cv_name' => Str::limit($file->getClientOriginalName(), 180, '')]);
        }

        $to = array_values(array_filter(array_map('trim', explode(',', (string) (Setting::get('leads', 'notify_emails') ?: Setting::get('company', 'email'))))));
        if ($to) {
            try {
                Mail::to($to)->send(new JobApplicationReceived($app));
            } catch (\Throwable $e) {
                report($e);   // the application is saved; the office sees it in the panel
            }
        }

        return $this->done($request, $back);
    }

    protected function done(Request $request, string $back)
    {
        return $request->expectsJson() ? response()->json(['ok' => true]) : redirect()->to($back)->with('job_sent', true);
    }
}
