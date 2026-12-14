<?php

namespace App\Http\Controllers;

use App\Services\Audit;
use App\Services\Totp;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;

class AccountController extends Controller
{
    public function show(Request $request): View
    {
        $user = $request->user();
        $setup = null;
        if (! $user->hasTwoFactor() && $user->two_factor_secret) {
            $uri = Totp::uri(config('cdn.name'), $user->email, $user->two_factor_secret);
            $svg = (new Writer(new ImageRenderer(new RendererStyle(220, 1), new SvgImageBackEnd)))->writeString($uri);
            $setup = [
                'secret' => trim(chunk_split($user->two_factor_secret, 4, ' ')),
                'qr' => 'data:image/svg+xml;base64,'.base64_encode($svg),
            ];
        }

        return view('account.show', ['user' => $user, 'setup' => $setup, 'recoveryCodes' => session('recovery_codes')]);
    }

    public function password(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'current_password' => 'required|current_password',
            'password' => ['required', 'confirmed', 'different:current_password', Password::min(config('cdn.password_min'))],
        ]);
        $user = $request->user();
        $user->forceFill(['password' => $data['password']])->save();
        $user->endSessions($request->session()->getId());
        Audit::log('account.password_changed');

        return back()->with('ok', 'Password changed. Other sessions were signed out.');
    }

    public function startTwoFactor(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_if($user->hasTwoFactor(), 409);
        $user->forceFill(['two_factor_secret' => Totp::generateSecret(), 'two_factor_confirmed_at' => null])->save();

        return back();
    }

    public function confirmTwoFactor(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_if($user->hasTwoFactor() || ! $user->two_factor_secret, 409);
        $data = $request->validate(['code' => 'required|string|max:16']);
        $step = Totp::verify($user->two_factor_secret, $data['code']);
        if ($step === null) {
            return back()->withErrors(['code' => 'That code is not valid. Check the clock of your phone and try again.']);
        }
        $codes = array_map(fn () => bin2hex(random_bytes(5)), range(1, 8));
        $user->forceFill([
            'two_factor_confirmed_at' => now(),
            'two_factor_last_step' => $step,
            'two_factor_recovery_codes' => array_map(fn ($c) => hash('sha256', $c), $codes),
        ])->save();
        Audit::log('account.2fa_enabled');

        return back()->with('ok', 'Two-factor authentication is on.')
            ->with('recovery_codes', array_map(fn ($c) => substr($c, 0, 5).'-'.substr($c, 5), $codes));
    }

    public function disableTwoFactor(Request $request): RedirectResponse
    {
        $request->validate(['current_password' => 'required|current_password']);
        if (config('cdn.require_2fa')) {
            return back()->with('warn', 'Two-factor authentication is mandatory on this server.');
        }
        $request->user()->forceFill([
            'two_factor_secret' => null, 'two_factor_confirmed_at' => null,
            'two_factor_recovery_codes' => null, 'two_factor_last_step' => null,
        ])->save();
        Audit::log('account.2fa_disabled');

        return back()->with('ok', 'Two-factor authentication is off.');
    }
}
