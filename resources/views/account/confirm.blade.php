@extends($layout, ['scripts' => ['passkey.js'], 'pwa' => $user->role === 'monitor' ? 'monitor' : 'app'])

@section('content')
<div class="{{ $user->isAdmin() ? 'adm__head' : 'pagehead' }}"><h1 class="h1">Confirma que eres tú</h1></div>

<section class="card confirmbox">
  <p>Vas a hacer algo delicado. Para seguir, confirma tu identidad. La confirmación vale 10 minutos.</p>

  @if ($hasPasskey)
    <div data-passkey-box class="confirmbox__opt">
      <button class="btn" type="button" data-passkey="confirm" hidden><span class="spinner"></span><span class="btn__label">Confirmar con passkey</span></button>
      <p class="form-error" data-passkey-error role="alert" hidden></p>
    </div>
  @endif

  @if ($codeSent)
    <form method="post" action="/cuenta/confirmar/codigo" class="confirmbox__opt" data-once="Confirmando…">
      @csrf
      <label class="field"><span>Código que te hemos enviado a {{ $user->email }}</span>
        <input type="text" name="code" inputmode="numeric" autocomplete="one-time-code" pattern="[0-9 ]{6,7}" maxlength="7" required autofocus></label>
      <button class="btn {{ $hasPasskey ? 'btn--ghost' : '' }}" type="submit">Confirmar con el código</button>
    </form>
    <form method="post" action="/cuenta/confirmar/enviar" class="inline-form confirmbox__again" data-once>
      @csrf
      <span class="muted">¿No te ha llegado? Mira en spam o</span>
      <button class="link" type="submit">envíalo de nuevo</button>
    </form>
  @else
    <form method="post" action="/cuenta/confirmar/enviar" class="confirmbox__opt" data-once="Enviando…">
      @csrf
      <button class="btn {{ $hasPasskey ? 'btn--ghost' : '' }}" type="submit">Enviarme un código a {{ $user->email }}</button>
    </form>
  @endif
</section>
@endsection
