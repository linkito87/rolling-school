@if (session('info'))
  <div class="flash flash--info" role="status">{{ session('info') }}</div>
@endif
@if (session('ok'))
  <div class="flash flash--ok" role="status">{{ session('ok') }}</div>
@endif
@if (session('error'))
  <div class="flash flash--error" role="alert">{{ session('error') }}</div>
@endif
@foreach ($errors->all() as $message)
  <div class="flash flash--error" role="alert">{{ $message }}</div>
@endforeach
