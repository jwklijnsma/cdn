@extends('layouts.guest')
@section('title', 'Two-factor authentication')
@section('content')
  <p>Enter the 6-digit code from your authenticator app, or one of your recovery codes.</p>
  <form method="POST" action="{{ route('two-factor.verify') }}">
    @csrf
    <div class="field">
      <label for="code">Code</label>
      <input id="code" name="code" type="text" inputmode="numeric" autocomplete="one-time-code" required autofocus>
    </div>
    <button class="btn primary">Verify</button>
  </form>
  <div class="sep"></div>
  <p class="small muted"><a href="{{ route('login') }}">Start again</a></p>
@endsection
