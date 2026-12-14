@extends('layouts.app')
@section('title', 'Websites')
@section('lead', 'Domains served through your own edge network.')
@section('actions')
  @if (auth()->user()->hasRole('operator'))<a class="btn primary" href="{{ route('sites.create') }}">Add a website</a>@endif
@endsection
@section('content')
  <div class="grid">
    <div class="card"><div class="muted">Websites</div><div class="stat">{{ $sites->count() }}</div></div>
    <div class="card"><div class="muted">Proxied host names</div><div class="stat">{{ $sites->sum('proxied_count') }}</div></div>
    <div class="card"><div class="muted">Edge nodes online</div><div class="stat">{{ $online }} <span class="muted small">of {{ $nodes->count() }}</span></div></div>
    <div class="card"><div class="muted">Providers in use</div><div class="stat">{{ $nodes->pluck('provider_id')->unique()->count() }}</div></div>
  </div>

  <div class="card flush">
    @if ($sites->isEmpty())
      <div class="empty">
        <p>No websites yet.</p>
        @if (auth()->user()->hasRole('operator'))<a class="btn primary" href="{{ route('sites.create') }}">Add your first website</a>@endif
      </div>
    @else
      <div class="table-wrap">
        <table>
          <thead><tr><th>Domain</th><th>Status</th><th>Records</th><th>Proxied</th><th>Load balancing</th><th>DNS</th></tr></thead>
          <tbody>
          @foreach ($sites as $s)
            <tr>
              <td><a href="{{ route('sites.show', $s) }}"><b>{{ $s->domain }}</b></a></td>
              <td>@if ($s->status === 'active')<span class="badge ok"><span class="dot"></span>Active</span>@else<span class="badge warn">Paused</span>@endif</td>
              <td>{{ $s->records_count }}</td>
              <td>{{ $s->proxied_count }}</td>
              <td>{{ ucfirst($s->steering) }}</td>
              <td>
                @if ($s->dns_error)<span class="badge bad" title="{{ $s->dns_error }}">Not synced</span>
                @elseif ($s->dns_synced_at)<span class="badge ok">Synced</span>
                @else<span class="badge">Pending</span>@endif
              </td>
            </tr>
          @endforeach
          </tbody>
        </table>
      </div>
    @endif
  </div>
@endsection
