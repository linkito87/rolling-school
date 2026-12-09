@extends('layouts.app')

@section('content')
<section class="auth--photo">
  <div class="auth__side"><img src="{{ rd_asset('img/g-pista-1.webp') }}" alt="" width="900" height="600"><p class="auth__quote">Tu pista,<br>tus clases</p></div>
  <div class="auth__main">
  <div class="card auth__card">
    <h1 class="h2">Entra en tu app</h1>
    <p class="muted">Sin contraseñas: te enviamos un código de 6 cifras a tu email.</p>

    <form method="post" action="/entrar" class="stack">
      @csrf
      <label class="field">
        <span>Email</span>
        <input type="email" name="email" value="{{ $email }}" autocomplete="email" inputmode="email" required autofocus placeholder="tu@email.com">
      </label>
      <button class="btn btn--block" type="submit">Enviarme el código</button>
    </form>

    <p class="legal">Usa el email con el que hiciste la inscripción. ¿Aún no eres alumno? <a href="/inscripcion">Inscríbete</a>.</p>
  </div>
  </div>
</section>
@endsection
