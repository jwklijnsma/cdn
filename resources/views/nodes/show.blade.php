@extends('layouts.app')
@section('title', $node->name)
@section('lead', $node->provider->name.($node->location ? ' · '.$node->location : ''))
@section('actions')
  @if (auth()->user()->hasRole('operator'))<a class="btn" href="{{ route('nodes.edit', $node) }}">Edit</a>@endif
@endsection
@section('content')
  @php($canEdit = auth()->user()->hasRole('operator'))
  @php($k8s = $node->provider->kind === 'kubernetes')

  @if ($token)
    <div class="secret">
      <h2>Node token</h2>
      <p>Copy it now. It is shown once and only a hash is kept.</p>
      <pre><code id="token">{{ $token }}</code></pre>
      <button type="button" class="btn small" data-copy="token">Copy token</button>
    </div>
  @endif

  <div class="two">
    <div class="card">
      <h2>Status</h2>
      <dl class="kv">
        <dt>Health</dt><dd><x-health :node="$node" /></dd>
        <dt>Last sync</dt><dd>{{ $node->last_seen_at?->diffForHumans() ?? 'never' }}</dd>
        <dt>Agent</dt><dd>{{ $node->agent_version ?? '-' }}</dd>
        <dt>Config version</dt><dd class="mono">{{ $node->applied_version ? substr($node->applied_version, 0, 16) : '-' }}</dd>
        <dt>IPv4</dt><dd class="mono">{{ $node->ipv4 ?? '-' }}</dd>
        <dt>IPv6</dt><dd class="mono">{{ $node->ipv6 ?? '-' }}</dd>
        <dt>Weight / priority</dt><dd>{{ $node->weight }} / {{ $node->priority }}</dd>
      </dl>
      @if ($node->last_error)
        <div class="sep"></div>
        <p><b>Last error reported by the agent</b></p>
        <pre><code>{{ $node->last_error }}</code></pre>
      @endif
    </div>

    <div class="card">
      <h2>Install the agent</h2>
      @php($shown = $token ?? '<node token>')
      @if ($k8s)
        <p class="muted">Deploy the edge chart in the cluster. Use the address of its load balancer as the address of this node.</p>
        <pre><code id="install">helm upgrade --install cdn-edge oci://ghcr.io/jwklijnsma/charts/cdn-edge \
  --namespace cdn-edge --create-namespace \
  --set controlUrl={{ $controlUrl }} \
  --set token={{ $shown }}</code></pre>
      @else
        <p class="muted">Run the edge container on the VM (Docker or Podman), or use <code>edge/install.sh</code> from the repository for a systemd service.</p>
        <pre><code id="install">docker run -d --name cdn-edge --restart unless-stopped \
  -p 80:80 -p 443:443 -v cdn-cache:/var/cache/nginx \
  -e CDN_CONTROL_URL={{ $controlUrl }} \
  -e CDN_TOKEN={{ $shown }} \
  {{ $image }}</code></pre>
      @endif
      <button type="button" class="btn small" data-copy="install">Copy command</button>
    </div>
  </div>

  @if ($canEdit)
    <div class="two">
      <div class="card">
        <h2>New token</h2>
        <p class="muted">Issues a new token and blocks the current one at once. The agent stays offline until it has the new token.</p>
        <form method="POST" action="{{ route('nodes.token', $node) }}" data-confirm="Replace the token of {{ $node->name }}?">
          @csrf
          <button class="btn">Issue a new token</button>
        </form>
      </div>
      <div class="card">
        <h2>Delete this node</h2>
        <p class="muted">DNS stops answering with this node. Stop the agent on the server yourself.</p>
        <form method="POST" action="{{ route('nodes.destroy', $node) }}" data-confirm="Delete node {{ $node->name }}?">
          @csrf @method('DELETE')
          <button class="btn danger">Delete node</button>
        </form>
      </div>
    </div>
  @endif
@endsection
