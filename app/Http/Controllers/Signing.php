<?php

namespace App\Http\Controllers;

use App\Offers\CandidateSignature;
use App\Offers\OfferMail;
use App\Offers\Offers;
use App\Offers\Schema;
use App\Support\ModuleCatalog;
use App\Support\Portal;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

final class Signing
{
    private function valid(object $o): bool
    {
        return in_array($o->state, Offers::OPEN) && $o->token_hash && hash_equals($o->token_hash, (string) session('offer.key')) && ! Offers::expired($o);
    }

    private function verified(object $o): bool
    {
        $v = session('offer.verified');

        return $v && $v['until'] > time() && $v['id'] === $o->id && $v['generation'] === $o->generation && hash_equals($o->digest, $v['digest']);
    }

    private function current(bool $lock = false): object
    {
        abort_unless(session('offer.id') && app(ModuleCatalog::class)->active('hr') && Schema::ready(), 404);
        $o = Offers::load(session('offer.id'), $lock);
        abort_unless($this->valid($o), 410, 'This private link is no longer available.');

        return $o;
    }

    public function entry(Request $request)
    {
        if (! app(ModuleCatalog::class)->active('hr') || ! Schema::ready()) {
            abort(404);
        }
        if ($request->isMethod('get')) {
            return view('hr.sign', ['step' => 'entry']);
        }
        $raw = $request->input('invitation');
        $hash = is_string($raw) && preg_match('/^[0-9a-f]{64}$/D', $raw) ? hash('sha256', $raw) : '';
        $id = $hash ? (int) DB::table('hr_offers')->where('token_hash', $hash)->value('id') : null;
        $request->session()->forget('offer');
        if (! $id || Offers::expired(Offers::load($id))) {
            return response()->view('hr.sign', ['step' => 'closed'], 410);
        }
        $request->session()->regenerate();
        $request->session()->put('offer', ['id' => $id, 'key' => $hash]);

        return redirect('/sign/review');
    }

    public function review()
    {
        if (! session('offer.id') || ! app(ModuleCatalog::class)->active('hr') || ! Schema::ready()) {
            return response()->view('hr.sign', ['step' => 'closed'], 410);
        }
        $o = Offers::load(session('offer.id'));
        if ($o->state === 'Signed' && $this->verified($o) && session('offer.receipt')) {
            $delivery = DB::table('hr_offer_copies')->where(['offer' => $o->id, 'party' => 'candidate'])->value('state');

            return view('hr.sign', ['step' => 'signed', 'o' => $o, 'delivery' => $delivery]);
        }
        if (! $this->valid($o)) {
            return response()->view('hr.sign', ['step' => 'closed'], 410);
        }
        if (! $this->verified($o)) {
            return view('hr.sign', ['step' => 'code']);
        }
        $o = DB::transaction(function () {
            $o = $this->current(true);
            if ($o->state === 'Sent') {
                Offers::state($o, 'Viewed');
            }

            return $o;
        });
        session()->put('offer.review', $o->digest);

        return view('hr.sign', ['step' => 'review', 'o' => $o]);
    }

    public function code()
    {
        $challenge = DB::transaction(function () {
            $o = $this->current(true);
            $key = 'sign-email-'.$o->id;
            if (RateLimiter::tooManyAttempts($key, 4) || RateLimiter::tooManyAttempts($key.'-wait', 1)) {
                Portal::error('Please wait before requesting another code. Up to four codes are available in 15 minutes.');
            }
            RateLimiter::hit($key, 900);
            RateLimiter::hit($key.'-wait', 45);
            $code = (string) random_int(10000000, 99999999);
            $challenge = bin2hex(random_bytes(32));
            try {
                OfferMail::code($o, $code);
            } catch (\Throwable) {
                Portal::error('We could not send your code. Contact the person who invited you.');
            }
            DB::table('hr_offers')->where('id', $o->id)->update([
                'otp' => Hash::make($code),
                'otp_until' => now('UTC')->addMinutes(10),
                'challenge' => hash('sha256', $challenge),
                'attempts' => 0,
            ]);
            Offers::event($o->id, 'Verification code requested');

            return $challenge;
        });
        session()->forget(['offer.verified', 'offer.review']);
        session()->put('offer.challenge', $challenge);

        return redirect('/sign/review')->with('ok', 'Check your inbox. Your code expires in 10 minutes.');
    }

    public function verify(Request $request)
    {
        $request->validate(['otp' => 'required|string|digits:8']);
        $proof = DB::transaction(function () use ($request) {
            $o = $this->current(true);
            if (! $o->otp || $o->attempts >= 5 || $o->otp_until <= now('UTC')->toDateTimeString() || ! hash_equals((string) $o->challenge, hash('sha256', (string) session('offer.challenge')))) {
                return null;
            }
            $q = DB::table('hr_offers')->where('id', $o->id);
            if (! Hash::check($request->otp, $o->otp)) {
                $q->increment('attempts');
                Offers::event($o->id, 'Incorrect verification code');

                return null;
            }
            $q->update(['otp' => null, 'otp_until' => null, 'challenge' => null]);
            Offers::event($o->id, 'Candidate email verified');

            return [
                'id' => $o->id,
                'generation' => $o->generation,
                'at' => now('UTC')->toIso8601String(),
                'until' => time() + 1200,
                'digest' => $o->digest,
            ];
        });
        if (! $proof) {
            Portal::error('This code is incorrect or expired. Request a new code after five attempts.');
        }
        $request->session()->regenerate();
        session()->forget('offer.challenge');
        session()->put('offer.verified', $proof);

        return redirect('/sign/review');
    }

    public function pdf(Request $request)
    {
        abort_unless(session('offer.id') && app(ModuleCatalog::class)->active('hr') && Schema::ready(), 404);
        $o = Offers::load(session('offer.id'));
        $final = $o->state === 'Signed' && session('offer.receipt');
        abort_unless($this->verified($o) && ($final || $this->valid($o)), 403);
        try {
            $pdf = Offers::download($o, $final);
        } catch (ValidationException $failure) {
            if (! $final || ! isset($failure->errors()['signed_pdf'])) {
                throw $failure;
            }

            return redirect('/sign/review')->withErrors(['form' => 'Your offer is already signed. We could not retrieve the signed PDF. Please contact HR. You do not need to sign again.']);
        }
        Offers::event($o->id, $final ? 'Candidate opened signed PDF' : 'Candidate opened approved PDF');
        if ($request->boolean('view')) {
            $pdf->headers->set('Content-Disposition', 'inline; filename="'.$o->reference.'.pdf"');
        }

        return $pdf;
    }

    public function decide(Request $request, string $action)
    {
        $accept = $action === 'accept';
        $request->validate(['digest' => 'required|string|size:64'] + ($accept ? ['consent' => 'accepted'] : ['decline' => 'accepted']));
        $stage = 'review';
        try {
            $id = DB::transaction(function () use ($request, $accept, &$stage) {
                $o = $this->current(true);
                abort_unless($this->verified($o) && session('offer.review') === $o->digest && hash_equals($o->digest, $request->input('digest')), 403);
                Offers::samePerson($o);
                if ($accept) {
                    $stage = 'signature';
                    $signature = CandidateSignature::fromRequest($request, $o->data['name']);
                    $stage = 'finalize';
                    Offers::finalize($o, $signature, session('offer.verified'));
                } else {
                    $stage = 'decline';
                    Offers::state($o, 'Declined', null, 'Candidate declined after email verification · version '.$o->version);
                }

                return $o->id;
            });
        } catch (ValidationException $failure) {
            if (isset($failure->errors()['signed_pdf'])) {
                return redirect('/sign/review')->withErrors(['form' => 'We could not verify the saved PDF. Your offer has not been signed. Please contact HR.']);
            }
            throw $failure;
        } catch (HttpExceptionInterface $expected) {
            throw $expected;
        } catch (\Throwable $error) {
            // Never log the request, bound SQL values, signature, token, email or PDF.
            $incident = strtoupper(bin2hex(random_bytes(5)));
            logger()->error('Offer submission interrupted', [
                'reference' => $incident,
                'stage' => $stage,
                'exception' => $error::class,
                'source' => basename($error->getFile()).':'.$error->getLine(),
                'driver_code' => $error instanceof QueryException ? ($error->errorInfo[1] ?? null) : null,
            ]);

            return redirect('/sign/review')->withErrors(['form' => 'We could not confirm your submission. Check the status before trying again. If this continues, give HR reference '.$incident.'.']);
        }
        session()->forget(['offer.key', 'offer.review', 'offer.challenge']);
        if (! $accept) {
            session()->forget('offer');

            return view('hr.sign', ['step' => 'declined']);
        }
        session()->put('offer.receipt', true);
        // Copies were committed with the signature. Cron recovers work after an interrupted request.
        app()->terminating(function () use ($id) {
            try {
                OfferMail::work($id);
            } catch (\Throwable) {
                logger()->warning('Private offer copies pending', ['id' => $id]);
            }
        });

        return redirect('/sign/review');
    }
}
