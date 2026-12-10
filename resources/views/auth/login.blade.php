@extends('layouts.app', ['scripts' => ['passkey.js'], 'flashInCard' => true])

@section('content')
<section class="auth--photo">
  <div class="auth__side"><img src="{{ rd_asset('img/g-pista-1.webp') }}" alt="" width="900" height="600"><p class="auth__quote">Tu pista,<br>tus clases</p></div>
  <div class="auth__main">
  <div class="card auth__card">
    <h1 class="h2">Entra en tu app</h1>
    <p class="muted">Sin contraseñas: con tu passkey o con un código de 6 cifras que te enviamos por email.</p>

    <div data-passkey-box class="stack">
      <button class="btn btn--block btn--dark" type="button" data-passkey="login" hidden><span class="spinner"></span><span class="btn__label">Entrar con passkey</span></button>
      <p class="form-error" data-passkey-error role="alert" hidden></p>
    </div>
    <p class="authsep"><span>o con un código por email</span></p>

    @include('partials.flash')
    <form method="post" action="/entrar" class="stack" data-once="Enviando…">
      @csrf
      <label class="field">
        <span>Email</span>
        <input type="email" name="email" value="{{ old('email', $email) }}" autocomplete="email" inputmode="email" required autofocus placeholder="tu@email.com">
      </label>
      <button class="btn btn--block" type="submit">Enviarme el código</button>
    </form>

    <p class="legal">Usa el email con el que hiciste la inscripción. ¿Aún no eres alumno? <a href="/inscripcion">Inscríbete</a>.</p>
  </div>
  </div>
</section>
@endsection
