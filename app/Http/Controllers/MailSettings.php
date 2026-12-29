<?php

namespace App\Http\Controllers;

use App\Communication\Hub;
use App\Communication\Letter;
use App\Communication\Library;
use App\Communication\Postbox;
use App\Communication\Transport;
use App\Support\Portal;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\Rule;

final class MailSettings
{
    private const ZEPTO_HOST = 'smtp.zeptomail.in';

    // Only credentials already saved for this exact host may be reused.
    private function zeptoLogin(string $key): ?array
    {
        $login = Transport::account($key);
        if (! $login || strtolower(trim($login['host'])) !== self::ZEPTO_HOST || empty($login['username']) || empty($login['smtp_pass'])) {
            return null;
        }

        return ['username' => $login['username'], 'smtp_pass' => $login['smtp_pass']];
    }

    private function sharedZepto(Request $request)
    {
        $validated = $request->validate([
            'source' => ['required', Rule::in(['new', 'global', ...array_keys(Library::SENDERS)])],
            'port' => ['required', 'integer', Rule::in([587, 465])],
        ]);
        $source = $validated['source'];
        if ($source === 'new') {
            $login = $request->validate(['username' => 'required|string|max:200', 'smtp_pass' => 'required|string|max:500']);
        } else {
            $login = $this->zeptoLogin($source);
            Hub::check($login, 'Select a login already saved for smtp.zeptomail.in or enter a new one.');
        }
        $port = (int) $validated['port'];
        $config = $login + [
            'host' => self::ZEPTO_HOST,
            'port' => $port,
            'security' => $port === 465 ? 'ssl' : 'tls',
            'timeout' => 20,
        ];
        DB::transaction(function () use ($config, $source, $port) {
            $old = DB::table('com_accounts')->where('code', 'global')->lockForUpdate()->first();
            $previous = $old ? Crypt::decrypt($old->secret) : [];
            $same = $previous && $previous['host'] === $config['host']
                && (int) $previous['port'] === $port && $previous['security'] === $config['security']
                && (int) $previous['timeout'] === $config['timeout'] && $previous['username'] === $config['username']
                && hash_equals($previous['smtp_pass'], $config['smtp_pass']);
            if (! $same) {
                DB::table('com_accounts')->updateOrInsert(['code' => 'global'], [
                    'secret' => Crypt::encrypt($config),
                    'state' => 'Untested',
                    'checked' => null,
                    'updated_at' => now(),
                ]);
            }
            $senders = DB::table('com_senders')->whereIn('code', array_keys(Library::SENDERS));
            if ($same) {
                $senders->where('account', '!=', 'global');
            }
            $senders->update(['account' => 'global'] + self::resetIdentity());
            Hub::save(['live' => false]);
            Hub::event('Configured shared ZeptoMail SMTP', detail: $source.' · port '.$port.' · live sending off');
        });

        return redirect(Hub::BASE.'/settings/smtp?account=global')->with('ok', 'Saved ZeptoMail for all five senders. Live sending is off. Test the connection, then verify each address you plan to use.');
    }

    public function show(Request $request, string $tab = 'organization')
    {
        abort_unless(isset(Library::TABS[$tab]), 404);
        $accounts = DB::table('com_accounts')->get(['code', 'state', 'checked'])->keyBy('code');
        $account = $request->query('account', 'global');
        abort_unless(is_string($account) && ($account === 'global' || isset(Library::SENDERS[$account])), 404);
        $config = $tab === 'smtp' ? (Transport::account($account) ?? []) : [];
        unset($config['smtp_pass']);
        $p = Hub::prefs();
        $templates = Hub::templates();
        $senders = Hub::senders();
        $zeptoSources = [];
        if ($tab === 'smtp') {
            foreach (['global' => 'Shared account'] + $senders->pluck('name', 'code')->all() as $key => $label) {
                if ($accounts->has($key) && $this->zeptoLogin($key)) {
                    $zeptoSources[$key] = $label;
                }
            }
        }
        $sigs = DB::table('com_signatures')->orderBy('sender')->get();
        $selected = $templates->get((string) $request->query('template')) ?? $templates->first();
        $sign = $sigs->firstWhere('id', $request->integer('signature'));

        return view('communication.settings', compact('tab', 'p', 'accounts', 'account', 'config', 'templates', 'senders', 'sigs', 'selected', 'sign', 'zeptoSources'));
    }

    public function save(Request $request, string $tab)
    {
        if ($tab === 'smtp' && $request->input('preset') === 'zepto-in') {
            return $this->sharedZepto($request);
        }
        $rules = match ($tab) {
            'organization' => [
                'company_name' => 'required|string|max:120',
                'company_address' => 'nullable|string|max:500',
                'support' => 'required|email|max:190',
                'website_url' => 'required|url:https|max:200',
                'phone' => 'nullable|string|max:50',
                'udyam' => 'nullable|string|max:50',
                'founder_name' => 'required|string|max:120',
                'designation' => 'required|string|max:120',
                'signatory' => 'required|string|max:120',
            ],
            'branding' => [
                'accent' => 'required|regex:/^#[0-9A-Fa-f]{6}$/D',
                'footer' => 'nullable|string|max:700',
                'logo' => 'nullable|file|mimes:png,jpg,jpeg|max:1024',
                'signature_image' => 'nullable|file|mimes:png,jpg,jpeg|max:1024',
            ],
            'security' => ['hourly' => 'required|integer|min:1|max:120', 'daily' => 'required|integer|min:1|max:500'],
            'notifications' => ['notify' => 'required|boolean', 'live' => 'required|boolean'],
            'privacy' => ['copies' => 'required|boolean', 'stop_bounced' => 'required|boolean'],
            'documents' => ['files' => 'required|boolean', 'pdf' => 'required|boolean'],
            'routing' => [
                'routing' => 'required|array:'.implode(',', array_keys(Library::CATEGORIES)).'|size:5',
                'routing.*' => ['required', Rule::in(array_keys(Library::SENDERS))],
            ],
            default => null
        };
        if ($rules) {
            $d = $request->validate($rules);
            if ($tab === 'notifications' && $request->boolean('live')) {
                Hub::check(DB::table('com_senders')->whereNotNull('verified')->whereNotNull('tested')->exists(), 'Complete sender verification and a test email first.');
                if (! Hub::prefs()['live']) {
                    $request->validate(['confirm' => 'accepted']);
                }
            }
            if ($tab === 'branding') {
                foreach (['logo', 'signature_image'] as $field) {
                    if ($request->hasFile($field)) {
                        $d[$field] = Portal::image($request->file($field));
                    } elseif ($request->boolean('remove_'.$field)) {
                        $d[$field] = null;
                    } else {
                        unset($d[$field]);
                    }
                }
            }
            foreach ($d as $k => $x) {
                if (is_string($x)) {
                    Letter::resolved($x);
                }
            }
            if ($tab === 'routing') {
                foreach ($d['routing'] as $category => $sender) {
                    DB::table('com_templates')->where('category', $category)->whereNotIn('code', ['founder', 'experience_letter'])->update(['sender' => $sender, 'updated_at' => now()]);
                }
            }
            Hub::save($d);
        } elseif ($tab === 'smtp') {
            $key = $request->validate(['account' => ['required', Rule::in(['global', ...array_keys(Library::SENDERS)])]])['account'];
            $d = $request->validate([
                'host' => ['required', 'string', 'max:190', 'regex:/^[a-z0-9.-]+$/iD'],
                'port' => [
                    'required',
                    'integer',
                    Rule::in(app()->environment('testing') ? [25, 465, 587, 2525, 28854] : [25, 465, 587, 2525]),
                ],
                'username' => 'required|string|max:200',
                'smtp_pass' => 'nullable|string|max:500',
                'security' => 'required|in:tls,ssl',
                'timeout' => 'required|integer|min:3|max:30',
            ]);
            $old = Transport::account($key);
            if (empty($d['smtp_pass'])) {
                Hub::check($old && $old['host'] === $d['host'] && $old['username'] === $d['username'] && (int) $old['port'] === (int) $d['port'] && $old['security'] === $d['security'], 'Enter the SMTP password for this account and endpoint.');
                $d['smtp_pass'] = $old['smtp_pass'];
            }
            DB::transaction(function () use ($key, $d) {
                DB::table('com_accounts')->updateOrInsert(['code' => $key], ['secret' => Crypt::encrypt($d), 'state' => 'Untested', 'checked' => null, 'updated_at' => now()]);
                DB::table('com_senders')->where('account', $key)->update(self::resetIdentity());
            });
            Hub::event('Updated SMTP account', detail: $key);

            return redirect(Hub::BASE.'/settings/smtp?account='.$key)->with('ok', 'Account saved. Test the connection and verify linked senders.');
        } elseif ($tab === 'identities') {
            $key = $request->validate(['code' => ['required', Rule::in(array_keys(Library::SENDERS))]])['code'];
            $d = $request->validate([
                'name' => ['required', 'string', 'max:120', 'not_regex:/[\r\n<>]/'],
                'email' => ['required', 'email', 'max:190', Rule::unique('com_senders', 'email')->ignore($key, 'code')],
                'account' => ['required', Rule::in(['global', $key])],
            ]);
            $d['email'] = Hub::addr($d['email']);
            Hub::check(explode('@', $d['email'])[1] !== strtolower((string) gethostname()), 'Use a verified business address.');
            $d['reply'] = Hub::addr($request->validate(['reply' => 'required|email|max:190'])['reply']);
            Hub::check($d['email'] === $d['reply'] || DB::table('com_senders')->where('email', $d['reply'])->whereNotNull('verified')->exists(), 'Reply-to must be this mailbox or another verified sender.');
            DB::table('com_senders')->where('code', $key)->update($d + self::resetIdentity());
        } elseif ($tab === 'templates') {
            $d = $request->validate([
                'code' => 'required|exists:com_templates,code',
                'subject' => ['required', 'string', 'max:240', 'not_regex:/[\r\n]/'],
                'body' => 'required|string|max:15000',
                'sender' => 'required|exists:com_senders,code',
                'attach' => 'nullable|boolean',
            ]);
            Letter::variables($d['subject']);
            Letter::variables($d['body']);
            $d['body'] = Letter::clean($d['body']);
            $d['attach'] = $request->boolean('attach') && in_array($d['code'], Library::ISSUED) && ! in_array($d['code'], ['revoked', 'expired']);
            if ($d['code'] === 'founder') {
                $d['sender'] = 'founder';
            }
            DB::table('com_templates')->where('code', $d['code'])->update($d + ['automate' => false, 'updated_at' => now()]);
            Hub::event('Edited email template', detail: $d['code']);

            return redirect(Hub::BASE.'/settings/templates?template='.$d['code'])->with('ok', 'Template saved. Review automation before enabling this template again.');
        } elseif ($tab === 'automation') {
            $codes = $request->validate(['codes' => 'nullable|array', 'codes.*' => 'string|exists:com_templates,code'])['codes'] ?? [];
            DB::transaction(function () use ($codes) {
                DB::table('com_templates')->update(['automate' => false]);
                DB::table('com_templates')->whereIn('code', $codes)->update(['automate' => true]);
            });
        } elseif ($tab === 'signatures') {
            $d = $request->validate([
                'sender' => 'required|exists:com_senders,code',
                'label' => 'required|string|max:100',
                'body' => 'required|string|max:1200',
            ]);
            $id = $request->integer('id');
            Letter::resolved($d['body']);
            DB::transaction(function () use ($request, $d, $id) {
                $q = DB::table('com_signatures')->where('sender', $d['sender']);
                $original = $id ? (clone $q)->lockForUpdate()->find($id) : null;
                Hub::check(! $id || $original, 'Keep the original sender when editing a signature.');
                Hub::check(! (clone $q)->where('label', $d['label'])->where('id', '!=', $id)->exists(), 'Choose a different signature label.');
                $preferred = $request->boolean('preferred') || $original?->preferred || ! (clone $q)->exists();
                if ($preferred) {
                    (clone $q)->update(['preferred' => false]);
                }
                $d += ['preferred' => $preferred, 'updated_at' => now()];
                if ($id) {
                    $q->where('id', $id)->update($d);
                } else {
                    DB::table('com_signatures')->insert($d + ['created_at' => now()]);
                }
            });
        } else {
            abort(404);
        }
        Hub::event('Updated communication settings', detail: $tab);

        return redirect(Hub::BASE.'/settings/'.$tab)->with('ok', 'Changes saved.');
    }

    private static function resetIdentity(): array
    {
        return [
            'challenge' => null,
            'expires' => null,
            'verified' => null,
            'tested' => null,
            'authorized_by' => null,
            'updated_at' => now(),
        ];
    }

    public function check(Request $request, string $key, string $action)
    {
        abort_unless($key === 'global' || isset(Library::SENDERS[$key]), 404);
        if ($action === 'connect') {
            $smtp = Transport::open($key);
            $smtp->stop();
            $result = 'Authenticated SMTP connection succeeded. No message was sent.';
        } else {
            $sender = DB::table('com_senders')->where('code', $key)->firstOrFail();
            $q = DB::table('com_senders')->where(['code' => $key, 'email' => $sender->email, 'updated_at' => $sender->updated_at]);
            if ($action === 'challenge') {
                $request->validate(['authorized' => 'accepted']);
                Hub::check(! RateLimiter::tooManyAttempts('com-proof-'.$key, 3), 'Wait before requesting another code.');
                RateLimiter::hit('com-proof-'.$key, 900);
                $code = (string) random_int(10000000, 99999999);
                Transport::test($sender, $sender->email, $code);
                $q->update(['challenge' => Hash::make($code), 'expires' => now()->addMinutes(10)] + self::resetIdentity());
                $result = 'Check the sender mailbox for the eight-digit code.';
            } elseif ($action === 'verify') {
                $request->validate(['otp' => 'required|digits:8']);
                $limit = 'com-attempt-'.$key;
                Hub::check(! RateLimiter::tooManyAttempts($limit, 5), 'Too many attempts. Wait 10 minutes.');
                RateLimiter::hit($limit, 600);
                Hub::check($sender->challenge && $sender->expires > now()->toDateTimeString() && Hash::check((string) $request->otp, $sender->challenge), 'Invalid or expired code.');
                $q->where('challenge', $sender->challenge)->update([
                    'challenge' => null,
                    'expires' => null,
                    'verified' => now(),
                    'authorized_by' => auth()->id(),
                    'updated_at' => now(),
                ]);
                RateLimiter::clear($limit);
                $result = 'Ownership confirmed. Send a test to your own inbox next.';
            } elseif ($action === 'test') {
                Postbox::ready($sender, true);
                $messageId = Transport::test($sender, $request->user()->email);
                $q->update(['tested' => now(), 'updated_at' => now()]);
                Hub::event('SMTP test accepted', detail: substr($key.' · '.$messageId, 0, 190));
                $result = 'SMTP accepted a test for your admin address. Check your inbox before enabling live delivery.';
            } elseif ($action === 'revoke') {
                $q->update(self::resetIdentity());
                $result = 'Sender authorization removed.';
            } else {
                abort(404);
            }
        }
        Hub::event('Email identity '.$action, detail: $key);

        return back()->with('ok', $result);
    }
}
