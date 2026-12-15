@php
  $me = auth()->user();
  $site = $site ?? null;
  $item = fn (string $route, string $label, $param = null, ?string $match = null) =>
      '<a class="side-item '.(request()->routeIs($match ?? $route) ? 'on' : '').'" href="'.e(route($route, $param)).'">'.e($label).'</a>';
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="robots" content="noindex, nofollow">
  <title>@yield('title') · {{ config('cdn.name') }}</title>
  <link rel="icon" href="{{ asset('favicon.svg') }}" type="image/svg+xml">
  <link rel="stylesheet" href="{{ asset('css/app.css') }}?v={{ config('cdn.version') }}">
  <script src="{{ asset('js/app.js') }}?v={{ config('cdn.version') }}" defer></script>
</head>
<body>
<header class="topbar">
  <a class="brand" href="{{ route('dashboard') }}">
    <img src="{{ asset('favicon.svg') }}" alt="">
    <span>{{ config('cdn.name') }}</span>
    <span class="mono muted version">{{ config('cdn.version') }}</span>
  </a>
  <div class="spacer"></div>
  <a href="{{ route('account.show') }}" title="Your account">{{ $me->email }}</a>
  <span class="badge">{{ $me->role }}</span>
  <form method="POST" action="{{ route('logout') }}" class="inline">
    @csrf
    <button class="btn small">Sign out</button>
  </form>
</header>
<div class="shell">
  <nav class="sidebar" aria-label="Main">
    @if ($site?->exists)
      <a class="side-item" href="{{ route('dashboard') }}">← All websites</a>
      <span class="side-head">Website</span>
      <div class="side-site">{{ $site->domain }}</div>
      {!! $item('sites.show', 'Overview', $site) !!}
      {!! $item('sites.dns', 'DNS', $site) !!}
      {!! $item('sites.traffic', 'Load balancing', $site) !!}
      {!! $item('sites.caching', 'Caching', $site) !!}
      {!! $item('sites.tls', 'SSL/TLS and origin', $site) !!}
    @else
      {!! $item('dashboard', 'Websites', null, 'dashboard') !!}
      <span class="side-head">Edge network</span>
      {!! $item('nodes.index', 'Edge nodes', null, 'nodes.*') !!}
      {!! $item('providers.index', 'Providers', null, 'providers.*') !!}
      @if ($me->hasRole('admin'))
        <span class="side-head">Administration</span>
        {!! $item('users.index', 'Users', null, 'users.*') !!}
        {!! $item('audit.index', 'Audit log') !!}
      @endif
      <span class="side-head">You</span>
      {!! $item('account.show', 'Account and security', null, 'account.*') !!}
    @endif
  </nav>
  <main class="main">
    <div class="page-head">
      <div>
        <h1>@yield('title')</h1>
        @hasSection('lead')<p class="muted">@yield('lead')</p>@endif
      </div>
      <div class="spacer"></div>
      @yield('actions')
    </div>
    <x-flash />
    @yield('content')
  </main>
</div>
</body>
</html>
