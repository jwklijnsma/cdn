@extends('layouts.app')
@section('title', 'Caching')
@section('lead', 'What the edge nodes keep of '.$site->domain.' and for how long.')
@section('content')
  @php($canEdit = auth()->user()->hasRole('operator'))
  <div class="two">
    <div class="card">
      <h2>Cache settings</h2>
      <form method="POST" action="{{ route('sites.caching.update', $site) }}">
        @csrf @method('PUT')
        <label class="check">
          <input type="checkbox" name="cache_enabled" value="1" @checked($site->cache_enabled) @disabled(! $canEdit)>
          <span><b>Cache responses on the edge</b> Off: every request is passed to the origin.</span>
        </label>
        <div class="field">
          <label for="cache_ttl">Default time to keep a response (seconds)</label>
          <input id="cache_ttl" name="cache_ttl" type="number" min="1" max="31536000" value="{{ $site->cache_ttl }}" @disabled(! $canEdit)>
          <div class="hint">Used when the origin sends no <code>Cache-Control</code> or <code>Expires</code>. Responses that set a cookie and requests with an <code>Authorization</code> header are never cached.</div>
        </div>
        @if ($canEdit)<button class="btn primary">Save</button>@endif
      </form>
    </div>

    @if ($canEdit)
      <div class="card">
        <h2>Purge</h2>
        <form method="POST" action="{{ route('sites.caching.purge', $site) }}">
          @csrf
          <input type="hidden" name="kind" value="urls">
          <div class="field">
            <label for="urls">URLs, one per line</label>
            <textarea id="urls" name="urls" class="mono" placeholder="https://www.{{ $site->domain }}/css/site.css">{{ old('urls') }}</textarea>
            <div class="hint">Exact URLs including the query string, up to 100 at a time.</div>
          </div>
          <button class="btn primary">Purge these URLs</button>
        </form>
        <div class="sep"></div>
        <form method="POST" action="{{ route('sites.caching.purge', $site) }}" data-confirm="Purge everything of {{ $site->domain }}? The origin gets all requests until the cache is warm again.">
          @csrf
          <input type="hidden" name="kind" value="all">
          <button class="btn danger">Purge everything</button>
        </form>
      </div>
    @endif
  </div>

  <div class="card flush">
    <div class="card-head"><h2>Recent purges</h2></div>
    @if ($purges->isEmpty())
      <div class="empty">Nothing was purged yet.</div>
    @else
      <table>
        <thead><tr><th>When</th><th>By</th><th>What</th></tr></thead>
        <tbody>
        @foreach ($purges as $purge)
          <tr>
            <td class="nowrap">{{ $purge->created_at->diffForHumans() }}</td>
            <td>{{ $purge->user?->email ?? '-' }}</td>
            <td class="content">{{ $purge->kind === 'all' ? 'Everything' : count($purge->urls ?? []).' URL(s): '.\Illuminate\Support\Str::limit(implode(', ', $purge->urls ?? []), 160) }}</td>
          </tr>
        @endforeach
        </tbody>
      </table>
    @endif
  </div>
@endsection
