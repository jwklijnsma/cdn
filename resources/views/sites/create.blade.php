@extends('layouts.app')
@section('title', 'Add a website')
@section('lead', 'Enter the domain you want to serve through the CDN.')
@section('content')
  <div class="card narrow">
    <form method="POST" action="{{ route('sites.store') }}">
      @csrf
      <div class="field">
        <label for="domain">Domain</label>
        <input id="domain" name="domain" type="text" value="{{ old('domain') }}" placeholder="example.com" required autofocus>
        <div class="hint">The zone is created in PowerDNS. Nothing changes for visitors until you point the domain at your nameservers.</div>
      </div>
      <div class="actions">
        <button class="btn primary">Add website</button>
        <a class="btn" href="{{ route('dashboard') }}">Cancel</a>
      </div>
    </form>
  </div>
  <div class="card narrow">
    <h2>Your nameservers</h2>
    <p class="muted">After adding the records, set these at the registrar of the domain:</p>
    @foreach ($nameservers as $ns)<div><code>{{ $ns }}</code></div>@endforeach
  </div>
@endsection
