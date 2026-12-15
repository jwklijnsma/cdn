@extends('layouts.app')
@section('title', 'Providers')
@section('lead', 'Where your edge nodes run: clouds, hosting companies or your own hardware.')
@section('actions')
  @if (auth()->user()->hasRole('operator'))<a class="btn primary" href="{{ route('providers.create') }}">Add a provider</a>@endif
@endsection
@section('content')
  <div class="card flush">
    @if ($providers->isEmpty())
      <div class="empty">No providers yet. Add the places where you run edge nodes; spreading nodes over several providers keeps you online when one has trouble.</div>
    @else
      <table>
        <thead><tr><th>Name</th><th>Kind</th><th>Vendor</th><th>Nodes</th><th></th></tr></thead>
        <tbody>
        @foreach ($providers as $provider)
          <tr>
            <td><b>{{ $provider->name }}</b>@if ($provider->notes)<div class="muted small">{{ $provider->notes }}</div>@endif</td>
            <td>{{ \App\Models\Provider::KINDS[$provider->kind] }}</td>
            <td>{{ $provider->vendor ?? '-' }}</td>
            <td>{{ $provider->nodes_count }}</td>
            <td class="right nowrap">
              @if (auth()->user()->hasRole('operator'))
                <a href="{{ route('providers.edit', $provider) }}">Edit</a> ·
                <form method="POST" class="inline" action="{{ route('providers.destroy', $provider) }}" data-confirm="Delete provider {{ $provider->name }}?">
                  @csrf @method('DELETE')
                  <button class="link danger">Delete</button>
                </form>
              @endif
            </td>
          </tr>
        @endforeach
        </tbody>
      </table>
    @endif
  </div>
@endsection
