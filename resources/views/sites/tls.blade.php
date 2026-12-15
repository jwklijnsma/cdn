@extends('layouts.app')
@section('title', 'SSL/TLS and origin')
@section('lead', 'HTTPS between visitors, the edge nodes and the origin of '.$site->domain.'.')
@section('content')
  @php($canEdit = auth()->user()->hasRole('operator'))
  <div class="two">
    <div class="card">
      <h2>Visitors to edge</h2>
      <form method="POST" action="{{ route('sites.tls.update', $site) }}">
        @csrf @method('PUT')
        <label class="check">
          <input type="checkbox" name="force_https" value="1" @checked($site->force_https) @disabled(! $canEdit)>
          <span><b>Always use HTTPS</b> Redirect HTTP to HTTPS for host names that have a certificate.</span>
        </label>
        <h2>Edge to origin</h2>
        <div class="row">
          <div class="field">
            <label for="origin_scheme">Protocol</label>
            <select id="origin_scheme" name="origin_scheme" @disabled(! $canEdit)>
              <option value="https" @selected($site->origin_scheme === 'https')>HTTPS</option>
              <option value="http" @selected($site->origin_scheme === 'http')>HTTP</option>
            </select>
          </div>
          <div class="field">
            <label for="origin_port">Port</label>
            <input id="origin_port" name="origin_port" type="number" min="1" max="65535" value="{{ $site->origin_port }}" placeholder="443 or 80" @disabled(! $canEdit)>
          </div>
        </div>
        <div class="field">
          <label for="origin_host">Host header sent to the origin</label>
          <input id="origin_host" name="origin_host" type="text" value="{{ $site->origin_host }}" placeholder="Same as the visitor asked for" @disabled(! $canEdit)>
        </div>
        <label class="check">
          <input type="checkbox" name="origin_tls_verify" value="1" @checked($site->origin_tls_verify) @disabled(! $canEdit)>
          <span><b>Verify the origin certificate</b> The origin must present a certificate from a public authority for the host name.</span>
        </label>
        @if ($canEdit)<button class="btn primary">Save</button>@endif
      </form>
    </div>

    <div class="card flush">
      <div class="card-head"><h2>Host names</h2></div>
      @if ($hosts->isEmpty())
        <div class="empty">No proxied host names yet.</div>
      @else
        <table><tbody>
          @foreach ($hosts as $host => $cert)
            <tr>
              <td class="mono">{{ $host }}</td>
              <td class="right">@if ($cert)<span class="badge ok">HTTPS · {{ $cert->label }}</span>@else<span class="badge warn">HTTP only</span>@endif</td>
            </tr>
          @endforeach
        </tbody></table>
      @endif
    </div>
  </div>

  <div class="card flush">
    <div class="card-head"><h2>Certificates</h2></div>
    @if ($site->certificates->isEmpty())
      <div class="empty">No certificate yet. Without one the edge nodes answer over HTTP only.</div>
    @else
      <div class="table-wrap">
        <table>
          <thead><tr><th>Label</th><th>Names</th><th>Expires</th><th>SHA-256</th><th></th></tr></thead>
          <tbody>
          @foreach ($site->certificates as $cert)
            <tr>
              <td><b>{{ $cert->label }}</b></td>
              <td class="mono content">{{ implode(', ', $cert->domains) }}</td>
              <td class="nowrap">
                @if ($cert->isExpired())<span class="badge bad">Expired</span>
                @elseif ($cert->not_after->lt(now()->addDays(21)))<span class="badge warn">{{ $cert->not_after->diffForHumans() }}</span>
                @else{{ $cert->not_after->toDateString() }}@endif
              </td>
              <td class="mono small">{{ substr($cert->fingerprint, 0, 16) }}…</td>
              <td class="right">
                @if ($canEdit)
                  <form method="POST" class="inline" action="{{ route('sites.tls.destroy', [$site, $cert]) }}" data-confirm="Delete this certificate? Its host names fall back to HTTP.">
                    @csrf @method('DELETE')
                    <button class="link danger">Delete</button>
                  </form>
                @endif
              </td>
            </tr>
          @endforeach
          </tbody>
        </table>
      </div>
    @endif
  </div>

  @if ($canEdit)
    <div class="card">
      <h2>Upload a certificate</h2>
      <p class="muted">The private key is stored encrypted and is only sent to your edge nodes.</p>
      <form method="POST" action="{{ route('sites.tls.store', $site) }}">
        @csrf
        <div class="field narrow">
          <label for="label">Label</label>
          <input id="label" name="label" type="text" value="{{ old('label') }}" placeholder="Wildcard 2027" required>
        </div>
        <div class="two">
          <div class="field">
            <label for="cert_pem">Certificate with chain (PEM)</label>
            <textarea id="cert_pem" name="cert_pem" class="mono" placeholder="-----BEGIN CERTIFICATE-----" required>{{ old('cert_pem') }}</textarea>
          </div>
          <div class="field">
            <label for="key_pem">Private key (PEM, no passphrase)</label>
            <textarea id="key_pem" name="key_pem" class="mono" placeholder="-----BEGIN PRIVATE KEY-----" autocomplete="off" required></textarea>
          </div>
        </div>
        <button class="btn primary">Upload certificate</button>
      </form>
    </div>
  @endif
@endsection
