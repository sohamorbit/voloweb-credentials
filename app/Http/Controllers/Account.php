<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Support\Portal;
use App\Support\Renderer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use PragmaRX\Google2FA\Google2FA;

class Account
{
    public function login(Request $request)
    {
        $data = $request->validate([
            'email' => 'required|email|max:255',
            'password' => 'required|string|max:255',
            'otp' => 'nullable|digits:6',
        ]);
        $user = Auth::getProvider()->retrieveByCredentials(['email' => strtolower($data['email'])]);
        if (! $user || ! Auth::getProvider()->validateCredentials($user, $data) || ! $user->active) {
            Portal::error('Sign-in details could not be verified.');
        }
        if ($user->mfa_secret) {
            if (empty($data['otp'])) {
                Portal::error('Enter your authenticator code.');
            }
            $step = (new Google2FA())->verifyKeyNewer($user->mfa_secret, $data['otp'] ?? '', (int) $user->mfa_last, 1);
            if (! $step || ! User::whereKey($user->id)->where('mfa_last', '<', $step)->update(['mfa_last' => $step])) {
                Portal::error('Enter a fresh six-digit authenticator code.');
            }
        }
        Auth::login($user);
        $request->session()->regenerate();
        session(['epoch' => $user->epoch]);
        Portal::audit('Signed in');

        return redirect('/admin');
    }

    public function logout(Request $request)
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/login');
    }

    public function forgot(Request $request)
    {
        $data = $request->validate(['email' => 'required|email|max:255']);
        $data['active'] = true;
        if (Portal::configureSmtp(Portal::settings())) {
            try {
                Password::sendResetLink($data);
            } catch (\Throwable $e) {
                Portal::audit('Reset delivery unavailable');
            }
        }

        return redirect('/forgot-password')->with('ok', 'If the account is active and mail is configured, a recovery link will arrive shortly.');
    }

    public function reset(Request $request)
    {
        $data = $request->validate([
            'token' => 'required|string',
            'email' => 'required|email',
            'password' => 'required|string|min:12|max:72|confirmed',
        ]);
        $data['active'] = true;
        $ok = Password::reset($data, function (User $u, $password) {
            $u->password = $password;
            $u->remember_token = Str::random(60);
            $u->epoch++;
            $u->save();
            Portal::audit('Password reset', null, null, $u->id);
        });
        if ($ok !== Password::PASSWORD_RESET) {
            Portal::error('This link is invalid or has expired.');
        }

        return redirect('/login')->with('ok', 'Password saved. Sign in with the new password.');
    }

    public function security(Request $request)
    {
        $u = $request->user();
        $secret = session('setup2fa');

        return view('account', [
            'secret' => $secret,
            'qr' => $secret ? Renderer::qrData('otpauth://totp/Credentials:'.rawurlencode($u->email).'?issuer=Credentials&secret='.$secret) : null,
        ]);
    }

    public function update(Request $request)
    {
        $request->validate(['password' => 'required|current_password', 'action' => 'required|in:setup,enable,disable,password']);
        $u = $request->user();
        if ($request->action === 'setup') {
            abort_if($u->mfa_secret, 403);
            session(['setup2fa' => (new Google2FA())->generateSecretKey()]);

            return redirect('/admin/account');
        }
        if ($request->action === 'password') {
            $request->validate(['new_password' => 'required|string|confirmed|min:12|max:72']);
            $u->password = $request->new_password;
        } else {
            $secret = $request->action === 'enable' ? session('setup2fa') : $u->mfa_secret;
            if (! $request->filled('otp') || ! $secret || ($request->action === 'enable' && $u->mfa_secret) || ! (new Google2FA())->verifyKey($secret, (string) $request->input('otp'), 1)) {
                Portal::error('Check the authenticator code.');
            }
            $u->mfa_secret = $request->action === 'enable' ? $secret : null;
            $u->mfa_last = $request->action === 'enable' ? (int) floor(time() / 30) : 0;
            session()->forget('setup2fa');
        }
        $u->epoch++;
        $u->save();
        session(['epoch' => $u->epoch]);
        Portal::audit('Account security updated', $request->action);

        return redirect('/admin/account')->with('ok', 'Account updated.');
    }
}
