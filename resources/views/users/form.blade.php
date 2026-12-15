@extends('layouts.app')
@section('title', $user->exists ? 'Edit '.$user->email : 'Add a user')
@section('content')
  <div class="card narrow">
    <form method="POST" action="{{ $user->exists ? route('users.update', $user) : route('users.store') }}">
      @csrf
      @if ($user->exists) @method('PUT') @endif
      <div class="field">
        <label for="name">Name</label>
        <input id="name" name="name" type="text" value="{{ old('name', $user->name) }}" required>
      </div>
      <div class="field">
        <label for="email">Email</label>
        <input id="email" name="email" type="email" value="{{ old('email', $user->email) }}" autocomplete="off" required>
      </div>
      <div class="field">
        <label for="role">Role</label>
        <select id="role" name="role">
          @foreach (\App\Models\User::ROLES as $role)<option @selected(old('role', $user->role) === $role)>{{ $role }}</option>@endforeach
        </select>
      </div>
      <div class="row">
        <div class="field">
          <label for="password">{{ $user->exists ? 'New password' : 'Password' }}</label>
          <input id="password" name="password" type="password" autocomplete="new-password" @required(! $user->exists)>
          <div class="hint">At least {{ config('cdn.password_min') }} characters.@if ($user->exists) Leave empty to keep the current one.@endif</div>
        </div>
        <div class="field">
          <label for="password_confirmation">Repeat</label>
          <input id="password_confirmation" name="password_confirmation" type="password" autocomplete="new-password" @required(! $user->exists)>
        </div>
      </div>
      @if ($user->exists)
        <label class="check">
          <input type="checkbox" name="is_active" value="1" @checked(old('is_active', $user->is_active))>
          <span><b>Active</b> Disabled accounts cannot sign in and are signed out at once.</span>
        </label>
      @endif
      <div class="actions">
        <button class="btn primary">{{ $user->exists ? 'Save' : 'Add user' }}</button>
        <a class="btn" href="{{ route('users.index') }}">Cancel</a>
      </div>
    </form>
  </div>

  @if ($user->exists)
    <div class="two">
      <div class="card">
        <h2>Reset two-factor authentication</h2>
        <p class="muted">For a lost phone: removes the authenticator and recovery codes and signs the user out. Two-factor is {{ $user->hasTwoFactor() ? 'on' : 'off' }}.</p>
        <form method="POST" action="{{ route('users.2fa.reset', $user) }}" data-confirm="Reset two-factor authentication of {{ $user->email }}?">
          @csrf
          <button class="btn" @disabled(! $user->hasTwoFactor())>Reset two-factor</button>
        </form>
      </div>
      <div class="card">
        <h2>Delete this user</h2>
        <p class="muted">The audit log keeps the entries of this user.</p>
        <form method="POST" action="{{ route('users.destroy', $user) }}" data-confirm="Delete {{ $user->email }}?">
          @csrf @method('DELETE')
          <button class="btn danger">Delete user</button>
        </form>
      </div>
    </div>
  @endif
@endsection
