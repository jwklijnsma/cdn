@extends('layouts.app')
@section('title', 'Account and security')
@section('lead', $user->name.' · '.$user->email)
@section('content')
  @if ($recoveryCodes)
    <div class="secret">
      <h2>Recovery codes</h2>
      <p>Each code signs you in once when you do not have your phone. Store them somewhere safe; they are not shown again.</p>
      <ul class="codes mono" id="codes">@foreach ($recoveryCodes as $code)<li>{{ $code }}</li>@endforeach</ul>
      <button type="button" class="btn small" data-copy="codes">Copy codes</button>
    </div>
  @endif

  <div class="two">
    <div class="card">
      <h2>Two-factor authentication</h2>
      @if ($user->hasTwoFactor())
        <p><span class="badge ok">On</span> since {{ $user->two_factor_confirmed_at->toDateString() }} · {{ count($user->two_factor_recovery_codes ?? []) }} recovery codes left</p>
        <form method="POST" action="{{ route('account.2fa.disable') }}" data-confirm="Turn off two-factor authentication?">
          @csrf @method('DELETE')
          <div class="field">
            <label for="disable_password">Current password</label>
            <input id="disable_password" name="current_password" type="password" autocomplete="current-password" required>
          </div>
          <button class="btn danger">Turn off</button>
        </form>
      @elseif ($setup)
        <ol class="steps">
          <li>Scan the code with an authenticator app, or enter the key by hand.</li>
          <li>Enter the 6-digit code the app shows.</li>
        </ol>
        <p><img class="qr" src="{{ $setup['qr'] }}" alt="QR code for the authenticator app"></p>
        <p class="mono">{{ $setup['secret'] }}</p>
        <form method="POST" action="{{ route('account.2fa.confirm') }}">
          @csrf
          <div class="field">
            <label for="code">Code</label>
            <input id="code" name="code" type="text" inputmode="numeric" autocomplete="one-time-code" required>
          </div>
          <button class="btn primary">Turn on</button>
        </form>
      @else
        <p class="muted">A second step at sign-in: a code from an authenticator app on your phone.</p>
        <form method="POST" action="{{ route('account.2fa.start') }}">
          @csrf
          <button class="btn primary">Set up two-factor authentication</button>
        </form>
      @endif
    </div>

    <div class="card">
      <h2>Change password</h2>
      <form method="POST" action="{{ route('account.password') }}">
        @csrf @method('PUT')
        <div class="field">
          <label for="current_password">Current password</label>
          <input id="current_password" name="current_password" type="password" autocomplete="current-password" required>
        </div>
        <div class="field">
          <label for="password">New password</label>
          <input id="password" name="password" type="password" autocomplete="new-password" required>
          <div class="hint">At least {{ config('cdn.password_min') }} characters.</div>
        </div>
        <div class="field">
          <label for="password_confirmation">Repeat the new password</label>
          <input id="password_confirmation" name="password_confirmation" type="password" autocomplete="new-password" required>
        </div>
        <button class="btn primary">Change password</button>
      </form>
    </div>
  </div>

  <div class="card">
    <h2>This account</h2>
    <dl class="kv">
      <dt>Role</dt><dd>{{ $user->role }}</dd>
      <dt>Last sign-in</dt><dd>{{ $user->last_login_at?->format('Y-m-d H:i') ?? '-' }}{{ $user->last_login_ip ? ' from '.$user->last_login_ip : '' }}</dd>
    </dl>
  </div>
@endsection
