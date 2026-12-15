@extends('layouts.app')
@section('title', 'Audit log')
@section('lead', 'Sign-ins and every change made through the panel.')
@section('actions')
  <form method="GET" action="{{ route('audit.index') }}" class="actions">
    <input type="search" name="q" value="{{ $q }}" placeholder="Action, user or subject" aria-label="Filter">
    <button class="btn">Filter</button>
  </form>
@endsection
@section('content')
  <div class="card flush">
    @if ($logs->isEmpty())
      <div class="empty">Nothing found.</div>
    @else
      <div class="table-wrap">
        <table>
          <thead><tr><th>When</th><th>Who</th><th>Action</th><th>Subject</th><th>Details</th><th>From</th></tr></thead>
          <tbody>
          @foreach ($logs as $log)
            <tr>
              <td class="nowrap" title="{{ $log->created_at->toIso8601String() }}">{{ $log->created_at->format('Y-m-d H:i:s') }}</td>
              <td>{{ $log->actor ?? '-' }}</td>
              <td><span class="badge {{ str_contains($log->action, 'failed') ? 'bad' : '' }}">{{ $log->action }}</span></td>
              <td class="content">{{ $log->subject ?? '-' }}</td>
              <td class="mono small content">{{ $log->meta ? json_encode($log->meta, JSON_UNESCAPED_SLASHES) : '' }}</td>
              <td class="mono small">{{ $log->ip ?? '-' }}</td>
            </tr>
          @endforeach
          </tbody>
        </table>
      </div>
      <div class="pager">
        @if ($logs->previousPageUrl())<a class="btn small" href="{{ $logs->previousPageUrl() }}">Newer</a>@endif
        <span class="muted">Page {{ $logs->currentPage() }} of {{ $logs->lastPage() }}</span>
        @if ($logs->nextPageUrl())<a class="btn small" href="{{ $logs->nextPageUrl() }}">Older</a>@endif
      </div>
    @endif
  </div>
@endsection
