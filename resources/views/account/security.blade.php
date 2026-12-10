@extends($layout, ['scripts' => ['passkey.js'], 'pwa' => $user->role === 'monitor' ? 'monitor' : 'app'])

@section('content')
@php $family = ! $user->isAdmin() && $user->role !== 'monitor'; @endphp
@if ($family)<a class="back" href="/app/perfil">← Mi cuenta</a>@endif
<div class="{{ $user->isAdmin() ? 'adm__head' : 'pagehead' }}"><h1 class="h1">{{ $family ? 'Cómo entras en la app' : 'Mi cuenta' }}</h1></div>

<section class="card">
  @unless ($family)<h2 class="h3">Cómo entras</h2>@endunless
  <p>Puedes entrar de dos formas, siempre con <strong>{{ $user->email }}</strong>:</p>
  <ul class="secways">
    <li><strong>Código por email.</strong> Siempre disponible: te enviamos un código de 6 cifras que caduca en 10 minutos.</li>
    <li><strong>Passkey.</strong> Entras con la huella, la cara o el PIN del móvil u ordenador, sin esperar el email. Es más segura que una contraseña porque no se puede copiar ni robar con un email falso.</li>
  </ul>
</section>

<section class="card" data-passkey-box>
  <h2 class="h3">Tus passkeys</h2>
  @forelse ($keys as $k)
    <div class="keyrow">
      <div><strong>{{ $k->name }}</strong><small class="muted">Creada el {{ fmt_date($k->created_at) }}{{ $k->last_used_at ? ' · usada por última vez el '.fmt_date($k->last_used_at) : ' · sin usar todavía' }}</small></div>
      <form method="post" action="/cuenta/passkeys/{{ $k->id }}/borrar" data-confirm-title="¿Quitar la passkey «{{ $k->name }}»?" data-confirm="Ya no podrás entrar con ella." data-confirm-ok="Quitar passkey">@csrf<button class="btn btn--ghost btn--sm" type="submit">Quitar</button></form>
    </div>
  @empty
    <p class="muted">Todavía no tienes ninguna.</p>
  @endforelse

  <div class="keyadd">
    <label class="field"><span>Nombre para reconocerla</span><input type="text" name="passkey_name" maxlength="80" placeholder="p. ej. iPhone de Marta"></label>
    <button class="btn" type="button" data-passkey="create" hidden><span class="spinner"></span><span class="btn__label">Añadir passkey en este dispositivo</span></button>
    <p class="small muted" data-passkey-unsupported hidden>Este navegador no admite passkeys. Prueba con Safari, Chrome o Edge actualizados.</p>
    <p class="form-error" data-passkey-error role="alert" hidden></p>
  </div>
</section>

@if ($user->role === 'monitor' && ! $user->isAdmin())
<div class="seclinks">
  <a class="card seclink instlink" href="#instalar" data-inst-open hidden>
    <span class="seclink__ico">@icon('download')</span>
    <span><strong>Instalar la app</strong><small>Tenla en tu pantalla de inicio para pasar lista con un toque.</small></span>
    <span aria-hidden="true">›</span>
  </a>
</div>
@endif
@endsection
