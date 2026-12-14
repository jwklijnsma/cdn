@extends('layouts.guest')
@section('title', 'Sign in')
@section('content')
  <form method="POST" action="{{ route('login.attempt') }}">
    @csrf
    <div class="field">
      <label for="email">Email</label>
      <input id="email" name="email" type="email" value="{{ old('email') }}" autocomplete="username" required autofocus>
    </div>
    <div class="field">
      <label for="password">Password</label>
      <input id="password" name="password" type="password" autocomplete="current-password" required>
    </div>
    <label class="check"><input type="checkbox" name="remember" value="1"> Keep me signed in on this device</label>
    <button class="btn primary">Sign in</button>
  </form>
@endsection
