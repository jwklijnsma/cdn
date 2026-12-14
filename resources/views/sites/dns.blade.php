@extends('layouts.app')
@section('title', 'DNS')
@section('lead', 'Records of '.$site->domain.', served by PowerDNS.')
@section('actions')
  @if (auth()->user()->hasRole('operator'))
    <form method="POST" action="{{ route('sites.dns.sync', $site) }}">@csrf <button class="btn">Sync to PowerDNS</button></form>
  @endif
@endsection
@section('content')
  @php($canEdit = auth()->user()->hasRole('operator'))
  @if ($site->dns_error)
    <div class="flash bad">PowerDNS is not up to date: {{ $site->dns_error }}</div>
  @endif

  @if ($canEdit)
    <div class="card">
      <h2>Add a record</h2>
      @include('sites._record-form', ['record' => null])
    </div>
  @endif

  <div class="card flush">
    @if ($records->isEmpty())
      <div class="empty">No records yet. Start with an <b>A</b> record for <code>@</code> or <code>www</code> that points to your origin server.</div>
    @else
      <div class="table-wrap">
        <table>
          <thead><tr><th>Type</th><th>Name</th><th>Content</th><th>Proxy status</th><th>TTL</th><th></th></tr></thead>
          <tbody>
          @foreach ($records as $record)
            <tr>
              <td><b>{{ $record->type }}</b></td>
              <td class="mono">{{ $record->name === '@' ? $site->domain : $record->name }}</td>
              <td class="mono content">{{ $record->priority !== null ? $record->priority.' ' : '' }}{{ $record->content }}</td>
              <td>
                @if ($record->proxied)<span class="badge proxy">Proxied</span>
                @else<span class="badge">DNS only</span>@endif
              </td>
              <td class="nowrap">{{ $record->proxied ? 'Auto' : $record->ttl.' s' }}</td>
              <td class="right nowrap">
                @if ($canEdit)
                  <button type="button" class="link" data-toggle="edit-{{ $record->id }}">Edit</button>
                  ·
                  <form method="POST" class="inline" action="{{ route('sites.dns.destroy', [$site, $record]) }}" data-confirm="Delete this {{ $record->type }} record?">
                    @csrf @method('DELETE')
                    <button class="link danger">Delete</button>
                  </form>
                @endif
              </td>
            </tr>
            @if ($canEdit)
              <tr id="edit-{{ $record->id }}" class="editing hidden">
                <td colspan="6">@include('sites._record-form', ['record' => $record])</td>
              </tr>
            @endif
          @endforeach
          </tbody>
        </table>
      </div>
    @endif
  </div>

  <div class="card">
    <h2>Nameservers</h2>
    <p class="muted">The domain must use these nameservers at its registrar. They are added to the zone for you.</p>
    @foreach ($nameservers as $ns)<div><code>{{ $ns }}</code></div>@endforeach
  </div>
@endsection
