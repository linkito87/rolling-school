@extends('layouts.app', ['flashInCard' => true])

@section('content')
<section class="auth--photo">
  <div class="auth__side"><img src="{{ rd_asset('img/g-pista-1.webp') }}" alt="" width="900" height="600"><p class="auth__quote">Tu pista,<br>tus clases</p></div>
  <div class="auth__main">
  <div class="card auth__card">
    @if ($user)
      <h1 class="h2">Entra en tu app</h1>
      <p class="muted">Vas a entrar como <strong>{{ $user->email }}</strong>.</p>
      @include('partials.flash')
      <form method="post" action="/entrar/enlace/{{ $token }}" data-once="Entrando…">@csrf @if (! empty($next))<input type="hidden" name="next" value="{{ $next }}">@endif<button class="btn btn--lg btn--block" type="submit">Entrar</button></form>
      <p class="legal">El enlace sirve una sola vez. Después podrás entrar con tu email y un código, o con una passkey.</p>
    @else
      <h1 class="h2">Este enlace ya no vale</h1>
      <p class="muted">Ha caducado o ya se ha usado. Entra con tu email y te enviamos un código.</p>
      @include('partials.flash')
      <a class="btn btn--lg btn--block" href="/entrar">Entrar con mi email</a>
    @endif
  </div>
  </div>
</section>
@endsection
