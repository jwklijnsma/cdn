@if (session('ok'))<div class="flash ok" role="status">{{ session('ok') }}</div>@endif
@if (session('warn'))<div class="flash warn" role="alert">{{ session('warn') }}</div>@endif
@if ($errors->any())
  <div class="flash bad" role="alert">
    <ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
  </div>
@endif
