@props(['node'])
@php
  [$class, $label] = match ($node->health()) {
      'online' => ['ok', 'Online'],
      'degraded' => ['warn', 'Config error'],
      'offline' => ['bad', 'Offline'],
      'never' => ['', 'Waiting for agent'],
      default => ['', 'Disabled'],
  };
@endphp
<span class="badge {{ $class }}"><span class="dot"></span>{{ $label }}</span>
@if ($node->state === 'draining')<span class="badge warn">Draining</span>@endif
@if (! $node->ipv4 && ! $node->ipv6)<span class="badge warn">No address</span>@endif
