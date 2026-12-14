<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Audit;
use App\Services\Totp;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class LoginController extends Controller
{
    /** Seconds a user has to finish the second step after the password was accepted. */
    private const CHALLENGE_TTL = 300;

    public function show(): View
    {
        return view('auth.login');
    }

    public function login(Request $request): RedirectResponse
    {
        $data = $request->validate(['email' => 'required|string|max:255', 'password' => 'required|string|max:1024']);
        $credentials = ['email' => strtolower(trim($data['email'])), 'password' => $data['password']];

        /** @var User|null $user */
        $user = Auth::validate($credentials) ? Auth::getLastAttempted() : null;
        if ($user === null || ! $user->is_active) {
            Audit::log('login.failed', actor: $credentials['email']);

            // One message for a wrong password, an unknown address and a disabled account.
            return back()->withInput($request->only('email'))->withErrors(['email' => 'These credentials do not match our records.']);
        }

        if ($user->hasTwoFactor()) {
            $request->session()->put('login', ['id' => $user->id, 'remember' => $request->boolean('remember'), 'at' => time()]);

            return redirect()->route('two-factor');
        }

        return $this->complete($request, $user, $request->boolean('remember'));
    }

    public function challenge(Request $request): View|RedirectResponse
    {
        return $this->pending($request) ? view('auth.two-factor') : redirect()->route('login');
    }

    public function verify(Request $request): RedirectResponse
    {
        $user = $this->pending($request);
        if ($user === null) {
            return redirect()->route('login')->withErrors(['email' => 'The sign-in took too long. Start again.']);
        }
        $data = $request->validate(['code' => 'required|string|max:64']);
        $code = trim($data['code']);

        $step = Totp::verify($user->two_factor_secret, $code, $user->two_factor_last_step);
        if ($step !== null) {
            $user->forceFill(['two_factor_last_step' => $step])->save();
        } elseif (! $this->useRecoveryCode($user, $code)) {
            Audit::log('login.2fa_failed', actor: $user->email);

            return back()->withErrors(['code' => 'That code is not valid.']);
        }

        return $this->complete($request, $user, (bool) $request->session()->get('login.remember'));
    }

    public function logout(Request $request): RedirectResponse
    {
        Audit::log('logout');
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }

    private function pending(Request $request): ?User
    {
        $login = $request->session()->get('login');
        if (! is_array($login) || time() - (int) $login['at'] > self::CHALLENGE_TTL) {
            $request->session()->forget('login');

            return null;
        }
        $user = User::find($login['id']);

        return $user && $user->is_active && $user->hasTwoFactor() ? $user : null;
    }

    private function useRecoveryCode(User $user, string $code): bool
    {
        $hash = hash('sha256', strtolower(str_replace([' ', '-'], '', $code)));
        $codes = $user->two_factor_recovery_codes ?? [];
        $index = array_search($hash, $codes, true);
        if ($index === false) {
            return false;
        }
        unset($codes[$index]);
        $user->forceFill(['two_factor_recovery_codes' => array_values($codes)])->save();
        Audit::log('login.recovery_code_used', actor: $user->email);

        return true;
    }

    private function complete(Request $request, User $user, bool $remember): RedirectResponse
    {
        $request->session()->forget('login');
        Auth::login($user, $remember);
        $request->session()->regenerate();
        $user->forceFill(['last_login_at' => now(), 'last_login_ip' => $request->ip()])->save();
        Audit::log('login');

        return redirect()->intended(route('dashboard'));
    }
}
