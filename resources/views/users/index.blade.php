@extends('layouts.app')
@section('title', 'Users')
@section('lead', 'Who can sign in, and what they may do.')
@section('actions')
  <a class="btn primary" href="{{ route('users.create') }}">Add a user</a>
@endsection
@section('content')
  <div class="card flush">
    <div class="table-wrap">
      <table>
        <thead><tr><th>Name</th><th>Email</th><th>Role</th><th>Two-factor</th><th>Status</th><th>Last sign-in</th><th></th></tr></thead>
        <tbody>
        @foreach ($users as $user)
          <tr>
            <td><b>{{ $user->name }}</b></td>
            <td>{{ $user->email }}</td>
            <td><span class="badge info">{{ $user->role }}</span></td>
            <td>@if ($user->hasTwoFactor())<span class="badge ok">On</span>@else<span class="badge warn">Off</span>@endif</td>
            <td>@if ($user->is_active)<span class="badge ok">Active</span>@else<span class="badge bad">Disabled</span>@endif</td>
            <td class="nowrap">{{ $user->last_login_at?->diffForHumans() ?? 'never' }}</td>
            <td class="right"><a href="{{ route('users.edit', $user) }}">Edit</a></td>
          </tr>
        @endforeach
        </tbody>
      </table>
    </div>
  </div>
  <div class="card">
    <h2>Roles</h2>
    <dl class="kv">
      <dt>viewer</dt><dd>Reads everything, changes nothing.</dd>
      <dt>operator</dt><dd>Manages websites, DNS, caching, certificates, edge nodes and providers.</dd>
      <dt>admin</dt><dd>Everything an operator does, plus users and the audit log.</dd>
    </dl>
  </div>
@endsection
