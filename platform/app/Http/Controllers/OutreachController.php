<?php

namespace App\Http\Controllers;

use App\Jobs\SendProspectProposal;
use App\Models\Prospect;
use App\Models\ProspectExclusion;
use App\Models\ProspectProposal;
use App\Services\Prospecting\Outreach;
use App\Services\Prospecting\ProposalWriter;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Pages opened from e-mails, through signed links (no login):
 * - the administrator reads a suggested proposal, may change it, and approves ("Sunt de acord") or drops it;
 * - a firm that received a proposal asks not to be contacted again.
 * The link only opens the page; nothing happens until a button on the page is pressed (mail scanners open links too).
 */
class OutreachController extends Controller
{
    public function review(ProspectProposal $proposal)
    {
        $proposal->load('prospect', 'digest');
        abort_unless($proposal->prospect, 404);

        return view('site.outreach.review', ['p' => $proposal, 'f' => $proposal->prospect, 'placeholders' => Outreach::placeholders($proposal->body)]);
    }

    public function decide(Request $request, ProspectProposal $proposal)
    {
        $proposal->load('prospect', 'digest');
        abort_unless($proposal->prospect, 404);
        // one decision at a time: two clicks (or two tabs) never send the same proposal twice
        $lock = Cache::lock('fp.proposal.decide.'.$proposal->id, 60);
        if (! $lock->get()) {
            return redirect()->to($request->fullUrl());
        }
        try {
            return $this->decideLocked($request, $proposal->fresh(['prospect', 'digest']));
        } finally {
            $lock->release();
        }
    }

    protected function decideLocked(Request $request, ProspectProposal $proposal)
    {
        if ($proposal->status !== 'pending') {
            return redirect()->to($request->fullUrl());   // decided already: the page says how
        }
        $recipient = $proposal->digest?->recipients ?: 'e-mail';

        if ($request->input('decision') === 'reject') {
            $proposal->forceFill(['status' => 'rejected', 'review_note' => 'Respinsă din e-mailul cu sugestii.'])->save();
            $proposal->prospect->log('proposal', 'Propunerea a fost respinsă din e-mailul cu sugestii.', 'info', ['proposal_id' => $proposal->id]);
            if ($request->boolean('forget')) {
                ProspectExclusion::remember($proposal->prospect, 'Respinsă la prospectarea automată');
                $proposal->prospect->forceFill(['status' => 'rejected', 'rejected_reason' => 'Respinsă la prospectarea automată'])->save();
            }

            return redirect()->to($request->fullUrl())->with('done', 'rejected');
        }

        $data = $request->validate([
            'subject' => ['required', 'string', 'max:190'],
            'body' => ['required', 'string', 'max:5000'],
            'to_email' => ['required', 'email:rfc', 'max:160'],
        ], [], ['subject' => 'subiectul', 'body' => 'mesajul', 'to_email' => 'adresa firmei']);
        if ($left = Outreach::placeholders($data['subject']."\n".$data['body'])) {
            return back()->withInput()->withErrors(['body' => 'Mai sunt de completat: '.implode(', ', $left).'.']);
        }
        // the link from the e-mail may fix the text, but sends only to the firm itself: its address found on its own site,
        // or another address on the same domain. Any other recipient is set from the panel, signed in.
        if (! $this->firmAddress(mb_strtolower(trim($data['to_email'])), $proposal)) {
            return back()->withInput()->withErrors(['to_email' => 'Din acest link se poate trimite doar la adresa firmei (sau la o adresă de pe domeniul ei). Altă adresă se pune din panou.']);
        }
        if (ProspectExclusion::where('email', mb_strtolower($data['to_email']))->where('reason', 'like', 'A cerut%')->exists()) {
            return back()->withInput()->withErrors(['to_email' => 'Această adresă a cerut să nu mai fie contactată.']);
        }

        $proposal->fill(['subject' => trim($data['subject']), 'body' => trim($data['body']), 'to_email' => mb_strtolower(trim($data['to_email']))]);
        $proposal->flags = ProposalWriter::review($proposal->subject."\n".$proposal->body, $proposal->prospect);
        $proposal->save();                                   // a changed text drops back to draft (model rule) ...
        $proposal->forceFill(['status' => 'approved', 'approved_at' => now(), 'approved_via' => 'email',   // ... and is approved here
            'approved_email' => Str::limit($recipient, 160, '')])->save();
        $proposal->prospect->log('proposal', 'Propunere aprobată din e-mailul cu sugestii, pentru trimitere la '.$proposal->to_email.'.', 'ok', ['proposal_id' => $proposal->id]);

        try {
            (new SendProspectProposal($proposal->id))->handle();
        } catch (\Throwable $e) {
            report($e);
            SendProspectProposal::dispatch($proposal->id)->delay(now()->addMinute()); // the mail server will be tried again
            $proposal->forceFill(['send_error' => Str::limit('Prima încercare a eșuat; se reîncearcă automat: '.$e->getMessage(), 490)])->save();
        }

        return redirect()->to($request->fullUrl())->with('done', 'approved');
    }

    protected function firmAddress(string $email, ProspectProposal $proposal): bool
    {
        $known = array_filter(array_map(fn ($e) => mb_strtolower(trim((string) $e)), [$proposal->getOriginal('to_email'), $proposal->prospect->email]));
        if (in_array($email, $known, true)) {
            return true;
        }
        $domain = Str::after($email, '@');
        $firmDomains = array_filter(array_map(fn ($v) => mb_strtolower(preg_replace('/^www\./', '', (string) $v)), [
            $proposal->prospect->domain ?? null, parse_url((string) $proposal->prospect->website, PHP_URL_HOST),
            $proposal->prospect->email ? Str::after(mb_strtolower($proposal->prospect->email), '@') : null,
        ]));
        $free = ['gmail.com', 'yahoo.com', 'yahoo.ro', 'outlook.com', 'hotmail.com', 'icloud.com', 'live.com', 'mail.com', 'proton.me', 'protonmail.com'];

        return $domain !== '' && ! in_array($domain, $free, true) && in_array($domain, $firmDomains, true);
    }

    public function optOutForm(Request $request)
    {
        return view('site.outreach.optout', ['email' => (string) $request->query('e'), 'done' => false]);
    }

    public function optOut(Request $request)
    {
        $email = mb_strtolower((string) $request->query('e'));
        $domain = mb_strtolower((string) $request->query('d')) ?: null;
        $reason = 'A cerut să nu mai fie contactată ('.now()->format('d.m.Y').')';
        if (! ProspectExclusion::where('email', $email)->where('reason', 'like', 'A cerut%')->exists()) {
            ProspectExclusion::create(['email' => $email ?: null, 'domain' => $domain, 'reason' => $reason]);
        }
        Prospect::where(fn ($q) => $q->where('email', $email)->when($domain, fn ($w) => $w->orWhere('domain', $domain)))
            ->each(function (Prospect $p) use ($reason) {
                $p->forceFill(['status' => 'rejected', 'rejected_reason' => $reason])->save();
                $p->log('optout', 'Firma a cerut să nu mai fie contactată.', 'warning');
                $p->proposals()->whereIn('status', ['draft', 'pending', 'approved'])->update(['status' => 'rejected', 'review_note' => 'Firma a cerut să nu mai fie contactată.']);
            });

        return view('site.outreach.optout', ['email' => $email, 'done' => true]);
    }
}
