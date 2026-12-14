{{-- $site, $types, $record (null for a new one) --}}
@php($id = $record?->id ?? 'new')
<form method="POST" data-record action="{{ $record ? route('sites.dns.update', [$site, $record]) : route('sites.dns.store', $site) }}">
  @csrf
  @if ($record) @method('PUT') @endif
  <div class="row record">
    <div>
      <label for="type-{{ $id }}">Type</label>
      <select id="type-{{ $id }}" name="type">
        @foreach ($types as $type)<option @selected(($record?->type ?? 'A') === $type)>{{ $type }}</option>@endforeach
      </select>
    </div>
    <div>
      <label for="name-{{ $id }}">Name</label>
      <input id="name-{{ $id }}" name="name" type="text" value="{{ $record?->name ?? '' }}" placeholder="@ or www" required>
    </div>
    <div>
      <label for="content-{{ $id }}">Content</label>
      <input id="content-{{ $id }}" name="content" type="text" value="{{ $record?->content ?? '' }}" placeholder="Origin address or target" required>
    </div>
    <div>
      <label for="ttl-{{ $id }}">TTL (s)</label>
      <input id="ttl-{{ $id }}" name="ttl" type="number" min="30" max="604800" value="{{ $record?->ttl ?? 300 }}" required>
    </div>
    <div data-for-priority>
      <label for="priority-{{ $id }}">Priority</label>
      <input id="priority-{{ $id }}" name="priority" type="number" min="0" max="65535" value="{{ $record?->priority ?? 10 }}">
    </div>
  </div>
  <div class="actions">
    <label class="check" data-for-proxy>
      <input type="checkbox" name="proxied" value="1" @checked($record ? $record->proxied : true)>
      <span><b>Proxied</b> Visitors get an edge node; the content is the origin the nodes fetch from.</span>
    </label>
    <div class="spacer"></div>
    <button class="btn primary">{{ $record ? 'Save' : 'Add record' }}</button>
  </div>
</form>
