@extends('layouts.app')
@section('title', 'Edge nodes')
@section('lead', 'The servers and clusters that answer your visitors. Each one runs the edge agent.')
@section('actions')
  @if (auth()->user()->hasRole('operator'))<a class="btn primary" href="{{ route('nodes.create') }}">Add a node</a>@endif
@endsection
@section('content')
  <div class="card flush">
    @if ($nodes->isEmpty())
      <div class="empty">
        <p>No edge nodes yet. A node is a VM or a Kubernetes cluster at any provider, with a public address.</p>
        @if (auth()->user()->hasRole('operator'))
          <a class="btn primary" href="{{ $providers ? route('nodes.create') : route('providers.create') }}">{{ $providers ? 'Add your first node' : 'Add a provider first' }}</a>
        @endif
      </div>
    @else
      <div class="table-wrap">
        <table>
          <thead><tr><th>Node</th><th>Provider</th><th>Location</th><th>Addresses</th><th>Status</th><th>Last sync</th><th>Config</th></tr></thead>
          <tbody>
          @foreach ($nodes as $node)
            <tr>
              <td><a href="{{ route('nodes.show', $node) }}"><b>{{ $node->name }}</b></a></td>
              <td>{{ $node->provider->name }} <span class="badge">{{ $node->provider->kind === 'kubernetes' ? 'Kubernetes' : 'VM' }}</span></td>
              <td>{{ $node->location ?? '-' }}</td>
              <td class="mono">{{ $node->ipv4 }}@if ($node->ipv4 && $node->ipv6)<br>@endif{{ $node->ipv6 }}</td>
              <td><x-health :node="$node" /></td>
              <td class="nowrap">{{ $node->last_seen_at?->diffForHumans() ?? 'never' }}</td>
              <td class="mono small">{{ $node->applied_version ? substr($node->applied_version, 0, 10) : '-' }}</td>
            </tr>
          @endforeach
          </tbody>
        </table>
      </div>
    @endif
  </div>
@endsection
