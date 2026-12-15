@extends('layouts.app')
@section('title', $node->exists ? 'Edit '.$node->name : 'Add an edge node')
@section('content')
  <div class="card narrow">
    <form method="POST" action="{{ $node->exists ? route('nodes.update', $node) : route('nodes.store') }}">
      @csrf
      @if ($node->exists) @method('PUT') @endif
      <div class="row">
        <div class="field">
          <label for="name">Name</label>
          <input id="name" name="name" type="text" value="{{ old('name', $node->name) }}" placeholder="ams-1" required>
        </div>
        <div class="field">
          <label for="provider_id">Provider</label>
          <select id="provider_id" name="provider_id" required>
            @foreach ($providers as $provider)
              <option value="{{ $provider->id }}" @selected((int) old('provider_id', $node->provider_id) === $provider->id)>{{ $provider->name }} ({{ $provider->kind === 'kubernetes' ? 'Kubernetes' : 'VM' }})</option>
            @endforeach
          </select>
        </div>
      </div>
      <div class="field">
        <label for="location">Location</label>
        <input id="location" name="location" type="text" value="{{ old('location', $node->location) }}" placeholder="Amsterdam, NL">
      </div>
      <div class="row">
        <div class="field">
          <label for="ipv4">Public IPv4</label>
          <input id="ipv4" name="ipv4" type="text" value="{{ old('ipv4', $node->ipv4) }}" placeholder="203.0.113.10">
        </div>
        <div class="field">
          <label for="ipv6">Public IPv6</label>
          <input id="ipv6" name="ipv6" type="text" value="{{ old('ipv6', $node->ipv6) }}" placeholder="2001:db8::10">
        </div>
      </div>
      <div class="hint">The address visitors connect to: the VM itself, or the load balancer in front of the edge pods of a cluster. Geo steering locates the node by this address. Leave both empty when you do not know it yet: the node gets no visitors until it has an address.</div>
      <div class="sep"></div>
      <div class="row">
        <div class="field">
          <label for="weight">Weight</label>
          <input id="weight" name="weight" type="number" min="1" max="1000" value="{{ old('weight', $node->weight) }}" required>
          <div class="hint">Share of visitors with weighted steering.</div>
        </div>
        <div class="field">
          <label for="priority">Priority</label>
          <input id="priority" name="priority" type="number" min="1" max="100" value="{{ old('priority', $node->priority) }}" required>
          <div class="hint">Failover steering: 1 is used first.</div>
        </div>
        <div class="field">
          <label for="state">State</label>
          <select id="state" name="state">
            @foreach (\App\Models\EdgeNode::STATES as $key => $label)<option value="{{ $key }}" @selected(old('state', $node->state) === $key)>{{ $label }}</option>@endforeach
          </select>
          <div class="hint">Draining: no new visitors, still serving.</div>
        </div>
      </div>
      <div class="actions">
        <button class="btn primary">{{ $node->exists ? 'Save' : 'Add node' }}</button>
        <a class="btn" href="{{ $node->exists ? route('nodes.show', $node) : route('nodes.index') }}">Cancel</a>
      </div>
    </form>
  </div>
@endsection
