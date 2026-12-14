<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/** Signs out deactivated accounts and, when 2FA is mandatory, holds users until they enrol. */
class AccountGuard
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if ($user && ! $user->is_active) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('login')->withErrors(['email' => 'This account is disabled.']);
        }
        if ($user && config('cdn.require_2fa') && ! $user->hasTwoFactor()
            && ! $request->routeIs('account.*', 'logout')) {
            return redirect()->route('account.show')->with('warn', 'Two-factor authentication is required. Set it up to continue.');
        }

        return $next($request);
    }
}
