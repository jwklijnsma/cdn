<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="robots" content="noindex, nofollow">
  <title>@yield('title') · {{ config('cdn.name') }}</title>
  <link rel="icon" href="{{ asset('favicon.svg') }}" type="image/svg+xml">
  <link rel="stylesheet" href="{{ asset('css/app.css') }}?v={{ config('cdn.version') }}">
</head>
<body>
<main class="guest">
  <div class="card">
    <div class="brand"><img src="{{ asset('favicon.svg') }}" alt=""> {{ config('cdn.name') }}</div>
    <x-flash />
    @yield('content')
  </div>
</main>
</body>
</html>
