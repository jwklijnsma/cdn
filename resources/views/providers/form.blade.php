@extends('layouts.app')
@section('title', $provider->exists ? 'Edit '.$provider->name : 'Add a provider')
@section('content')
  <div class="card narrow">
    <form method="POST" action="{{ $provider->exists ? route('providers.update', $provider) : route('providers.store') }}">
      @csrf
      @if ($provider->exists) @method('PUT') @endif
      <div class="field">
        <label for="name">Name</label>
        <input id="name" name="name" type="text" value="{{ old('name', $provider->name) }}" placeholder="Cloud A - Frankfurt" required>
      </div>
      <div class="row">
        <div class="field">
          <label for="kind">Kind</label>
          <select id="kind" name="kind">
            @foreach (\App\Models\Provider::KINDS as $key => $label)<option value="{{ $key }}" @selected(old('kind', $provider->kind) === $key)>{{ $label }}</option>@endforeach
          </select>
          <div class="hint">Decides which install instructions its nodes show.</div>
        </div>
        <div class="field">
          <label for="vendor">Vendor</label>
          <input id="vendor" name="vendor" type="text" value="{{ old('vendor', $provider->vendor) }}" placeholder="Company or on-prem">
        </div>
      </div>
      <div class="field">
        <label for="notes">Notes</label>
        <textarea id="notes" name="notes">{{ old('notes', $provider->notes) }}</textarea>
      </div>
      <div class="actions">
        <button class="btn primary">{{ $provider->exists ? 'Save' : 'Add provider' }}</button>
        <a class="btn" href="{{ route('providers.index') }}">Cancel</a>
      </div>
    </form>
  </div>
@endsection
