@extends('layouts.app')
@section('title', $site->domain)
@section('lead', 'Overview')
@section('content')
  @php($canEdit = auth()->user()->hasRole('operator'))
  <div class="grid">
    <div class="card">
      <div class="muted">CDN</div>
      <div class="stat">@if ($site->status === 'active')<span class="badge ok"><span class="dot"></span>Active</span>@else<span class="badge warn">Paused</span>@endif</div>
    </div>
    <div class="card"><div class="muted">Proxied host names</div><div class="stat">{{ count($hosts) }}</div></div>
    <div class="card"><div class="muted">Nodes taking traffic</div><div class="stat">{{ $nodes }}</div></div>
    <div class="card"><div class="muted">Certificates</div><div class="stat">{{ $site->certificates->count() }}</div></div>
  </div>

  @if ($site->dns_error)
    <div class="flash bad">PowerDNS is not up to date: {{ $site->dns_error }}</div>
  @endif

  <div class="two">
    <div class="card">
      <h2>Go live</h2>
      <ol class="steps">
        <li><a href="{{ route('sites.dns', $site) }}">Add the DNS records</a> of the domain and switch the web host names to <span class="badge proxy">Proxied</span>.</li>
        <li><a href="{{ route('sites.tls', $site) }}">Upload a certificate</a> so the edge nodes can answer over HTTPS.</li>
        <li>Set the nameservers of the domain at your registrar to:
          @foreach ($nameservers as $ns)<div><code>{{ $ns }}</code></div>@endforeach
        </li>
      </ol>
    </div>
    <div class="card">
      <h2>Summary</h2>
      <dl class="kv">
        <dt>Load balancing</dt><dd>{{ \App\Models\Site::STEERING[$site->steering] }}</dd>
        <dt>Caching</dt><dd>{{ $site->cache_enabled ? 'On, '.$site->cache_ttl.' s default' : 'Off' }}</dd>
        <dt>Origin</dt><dd>{{ strtoupper($site->origin_scheme) }}{{ $site->origin_port ? ', port '.$site->origin_port : '' }}</dd>
        <dt>Records</dt><dd>{{ $site->records->count() }}</dd>
        <dt>Last DNS sync</dt><dd>{{ $site->dns_synced_at?->diffForHumans() ?? 'never' }}</dd>
      </dl>
    </div>
  </div>

  <div class="card flush">
    <div class="card-head"><h2>Proxied host names</h2></div>
    @if ($hosts === [])
      <div class="empty">No host name is proxied yet. Visitors reach your origin directly.</div>
    @else
      <table><tbody>
        @foreach ($hosts as $host)<tr><td class="mono">{{ $host }}</td><td class="right"><span class="badge proxy">Proxied</span></td></tr>@endforeach
      </tbody></table>
    @endif
  </div>

  @if ($canEdit)
    <div class="two">
      <div class="card">
        <h2>{{ $site->status === 'active' ? 'Pause the CDN' : 'Resume the CDN' }}</h2>
        <p class="muted">Paused: DNS answers with your origin addresses and the edge nodes stop serving this website. Records stay as they are.</p>
        <form method="POST" action="{{ route('sites.update', $site) }}">
          @csrf @method('PUT')
          <input type="hidden" name="status" value="{{ $site->status === 'active' ? 'paused' : 'active' }}">
          <button class="btn">{{ $site->status === 'active' ? 'Pause' : 'Resume' }}</button>
        </form>
      </div>
      <div class="card">
        <h2>Delete this website</h2>
        <p class="muted">Removes the zone from PowerDNS with all records and certificates. This cannot be undone.</p>
        <form method="POST" action="{{ route('sites.destroy', $site) }}" data-confirm="Delete {{ $site->domain }} and its DNS zone?">
          @csrf @method('DELETE')
          <div class="field">
            <label for="confirm">Type <code>{{ $site->domain }}</code> to confirm</label>
            <input id="confirm" name="confirm" type="text" autocomplete="off" required>
          </div>
          <button class="btn danger">Delete website</button>
        </form>
      </div>
    </div>
  @endif
@endsection
