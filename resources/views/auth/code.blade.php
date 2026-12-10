@extends('layouts.app', ['flashInCard' => true])

@section('content')
<section class="auth--photo">
  <div class="auth__side"><img src="{{ rd_asset('img/g-pista-2.webp') }}" alt="" width="900" height="600"><p class="auth__quote">Ya casi<br>estás</p></div>
  <div class="auth__main">
  <div class="card auth__card">
    <h1 class="h2">Revisa tu email</h1>
    <p class="muted">Hemos enviado un código de 6 cifras a <strong>{{ $email }}</strong>. Caduca en 10 minutos.</p>
    @include('partials.flash')
    <form method="post" action="/entrar/codigo" class="stack" data-otp-form data-once="Entrando…">
      @csrf
      <label class="field">
        <span class="sr">Código de 6 cifras</span>
        <input class="otp" type="text" name="code" inputmode="numeric" pattern="[0-9]*" maxlength="6" autocomplete="one-time-code" required autofocus placeholder="······" aria-label="Código de 6 cifras">
      </label>
      <button class="btn btn--block" type="submit">Entrar</button>
    </form>
    <form method="post" action="/entrar/reenviar" class="inline-form" data-once>
      @csrf
      <span class="muted">¿No te ha llegado? Mira en spam o</span>
      <button class="link" type="submit">envíalo de nuevo</button>
    </form>
    <p class="legal"><a href="/entrar">Usar otro email</a></p>
  </div>
  </div>
</section>
@endsection
