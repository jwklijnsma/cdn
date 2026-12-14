<?php

use App\Http\Controllers\AccountController;
use App\Http\Controllers\AuditController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\CacheController;
use App\Http\Controllers\DnsRecordController;
use App\Http\Controllers\EdgeNodeController;
use App\Http\Controllers\ProviderController;
use App\Http\Controllers\SiteController;
use App\Http\Controllers\TlsController;
use App\Http\Controllers\TrafficController;
use App\Http\Controllers\UserController;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'show'])->name('login');
    Route::post('/login', [LoginController::class, 'login'])->middleware('throttle:login')->name('login.attempt');
    Route::get('/two-factor', [LoginController::class, 'challenge'])->name('two-factor');
    Route::post('/two-factor', [LoginController::class, 'verify'])->middleware('throttle:two-factor')->name('two-factor.verify');
});

Route::middleware(['auth', 'account'])->group(function () {
    Route::post('/logout', [LoginController::class, 'logout'])->name('logout');

    // Your own account: password and two-factor authentication.
    Route::get('/account', [AccountController::class, 'show'])->name('account.show');
    Route::put('/account/password', [AccountController::class, 'password'])->name('account.password');
    Route::post('/account/two-factor', [AccountController::class, 'startTwoFactor'])->name('account.2fa.start');
    Route::post('/account/two-factor/confirm', [AccountController::class, 'confirmTwoFactor'])->middleware('throttle:two-factor')->name('account.2fa.confirm');
    Route::delete('/account/two-factor', [AccountController::class, 'disableTwoFactor'])->name('account.2fa.disable');

    // Everyone signed in may look.
    Route::get('/', [SiteController::class, 'index'])->name('dashboard');
    Route::get('/sites/{site}', [SiteController::class, 'show'])->whereNumber('site')->name('sites.show');
    Route::get('/sites/{site}/dns', [DnsRecordController::class, 'index'])->name('sites.dns');
    Route::get('/sites/{site}/traffic', [TrafficController::class, 'show'])->name('sites.traffic');
    Route::get('/sites/{site}/caching', [CacheController::class, 'show'])->name('sites.caching');
    Route::get('/sites/{site}/tls', [TlsController::class, 'show'])->name('sites.tls');
    Route::get('/nodes', [EdgeNodeController::class, 'index'])->name('nodes.index');
    Route::get('/nodes/{node}', [EdgeNodeController::class, 'show'])->whereNumber('node')->name('nodes.show');
    Route::get('/providers', [ProviderController::class, 'index'])->name('providers.index');

    // Operators and administrators change things.
    Route::middleware('role:operator')->group(function () {
        Route::get('/sites/create', [SiteController::class, 'create'])->name('sites.create');
        Route::post('/sites', [SiteController::class, 'store'])->name('sites.store');
        Route::put('/sites/{site}', [SiteController::class, 'update'])->name('sites.update');
        Route::delete('/sites/{site}', [SiteController::class, 'destroy'])->name('sites.destroy');

        Route::scopeBindings()->group(function () {
            Route::post('/sites/{site}/dns', [DnsRecordController::class, 'store'])->name('sites.dns.store');
            Route::post('/sites/{site}/dns/sync', [DnsRecordController::class, 'sync'])->name('sites.dns.sync');
            Route::put('/sites/{site}/dns/{record}', [DnsRecordController::class, 'update'])->name('sites.dns.update');
            Route::delete('/sites/{site}/dns/{record}', [DnsRecordController::class, 'destroy'])->name('sites.dns.destroy');
            Route::delete('/sites/{site}/tls/{certificate}', [TlsController::class, 'destroy'])->name('sites.tls.destroy');
        });
        Route::put('/sites/{site}/traffic', [TrafficController::class, 'update'])->name('sites.traffic.update');
        Route::put('/sites/{site}/caching', [CacheController::class, 'update'])->name('sites.caching.update');
        Route::post('/sites/{site}/caching/purge', [CacheController::class, 'purge'])->name('sites.caching.purge');
        Route::put('/sites/{site}/tls', [TlsController::class, 'update'])->name('sites.tls.update');
        Route::post('/sites/{site}/tls', [TlsController::class, 'store'])->name('sites.tls.store');

        Route::get('/nodes/create', [EdgeNodeController::class, 'create'])->name('nodes.create');
        Route::post('/nodes', [EdgeNodeController::class, 'store'])->name('nodes.store');
        Route::get('/nodes/{node}/edit', [EdgeNodeController::class, 'edit'])->name('nodes.edit');
        Route::put('/nodes/{node}', [EdgeNodeController::class, 'update'])->name('nodes.update');
        Route::post('/nodes/{node}/token', [EdgeNodeController::class, 'token'])->name('nodes.token');
        Route::delete('/nodes/{node}', [EdgeNodeController::class, 'destroy'])->name('nodes.destroy');

        Route::resource('providers', ProviderController::class)->except(['index', 'show']);
    });

    // Administrators manage people and read the audit log.
    Route::middleware('role:admin')->group(function () {
        Route::resource('users', UserController::class)->except('show');
        Route::post('/users/{user}/reset-two-factor', [UserController::class, 'resetTwoFactor'])->name('users.2fa.reset');
        Route::get('/audit', AuditController::class)->name('audit.index');
    });
});
