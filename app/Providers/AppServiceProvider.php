<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        Blade::anonymousComponentPath(resource_path('views/components'));

        // Password guessing: 5 tries a minute per account and address, 20 per account, 30 per address.
        RateLimiter::for('login', fn (Request $request) => [
            Limit::perMinute(5)->by('login:'.strtolower(trim((string) $request->input('email'))).'|'.$request->ip()),
            Limit::perMinute(20)->by('login-account:'.strtolower(trim((string) $request->input('email')))),
            Limit::perMinute(30)->by('login-ip:'.$request->ip()),
        ]);
        // Six digits are quickly guessed without a limit.
        RateLimiter::for('two-factor', fn (Request $request) => Limit::perMinute(5)
            ->by('2fa:'.($request->session()->get('login.id') ?? $request->user()?->id ?? $request->ip())));
        RateLimiter::for('edge', fn (Request $request) => Limit::perMinute(120)
            ->by('edge:'.hash('sha256', (string) $request->bearerToken()).'|'.$request->ip()));
    }
}
