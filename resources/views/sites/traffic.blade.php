@extends('layouts.app')
@section('title', 'Load balancing')
@section('lead', 'How DNS spreads visitors of '.$site->domain.' over the edge nodes.')
@section('content')
  @php($canEdit = auth()->user()->hasRole('operator'))
  <div class="card">
    <h2>Steering policy</h2>
    <p class="muted">PowerDNS checks every edge node itself and only answers with nodes that respond. When all nodes fail a check it answers with all of them.</p>
    <form method="POST" action="{{ route('sites.traffic.update', $site) }}">
      @csrf @method('PUT')
      @foreach ($steering as $key => $label)
        <label class="check">
          <input type="radio" name="steering" value="{{ $key }}" @checked($site->steering === $key) @disabled(! $canEdit || ($key === 'geo' && ! $geoip))>
          <span>{{ $label }}@if ($key === 'geo' && ! $geoip) <span class="muted">· needs a GeoIP database in PowerDNS, see the documentation</span>@endif</span>
        </label>
      @endforeach
      <div class="field narrow">
        <label for="proxied_ttl">TTL of proxied names (seconds)</label>
        <input id="proxied_ttl" name="proxied_ttl" type="number" min="10" max="3600" value="{{ $site->proxied_ttl }}" @disabled(! $canEdit)>
        <div class="hint">How long resolvers keep an answer. Lower means faster failover and more DNS queries.</div>
      </div>
      @if ($canEdit)<button class="btn primary">Save</button>@endif
    </form>
  </div>

  <div class="card flush">
    <div class="card-head"><h2>Edge nodes</h2><div class="spacer"></div><a href="{{ route('nodes.index') }}">Manage nodes</a></div>
    @if ($nodes->isEmpty())
      <div class="empty">No edge nodes yet. Until there is one, proxied names are answered with your origin.</div>
    @else
      <div class="table-wrap">
        <table>
          <thead><tr><th>Node</th><th>Provider</th><th>Location</th><th>Addresses</th><th>Weight</th><th>Priority</th><th>Status</th></tr></thead>
          <tbody>
          @foreach ($nodes as $node)
            <tr>
              <td><a href="{{ route('nodes.show', $node) }}"><b>{{ $node->name }}</b></a></td>
              <td>{{ $node->provider->name }}</td>
              <td>{{ $node->location ?? '-' }}</td>
              <td class="mono">{{ $node->ipv4 }}@if ($node->ipv4 && $node->ipv6)<br>@endif{{ $node->ipv6 }}</td>
              <td>{{ $node->weight }}</td>
              <td>{{ $node->priority }}</td>
              <td><x-health :node="$node" /></td>
            </tr>
          @endforeach
          </tbody>
        </table>
      </div>
    @endif
  </div>

  <div class="card">
    <h2>What PowerDNS serves</h2>
    @forelse ($lua as $set)
      <p class="mono">{{ rtrim($set['name'], '.') }} <span class="muted">· TTL {{ $set['ttl'] }}</span></p>
      @foreach ($set['records'] as $content)<pre><code>{{ $content }}</code></pre>@endforeach
    @empty
      <p class="muted">No load-balanced names: no record is proxied, the website is paused or there is no active node.</p>
    @endforelse
  </div>
@endsection
