@extends('layouts.pwa', ['scripts' => $stripeJs ? ['pay.js'] : []])

@section('content')
<div class="pagehead"><h1 class="h1">Mi cuenta</h1></div>
@php $locked = ! \App\Http\Middleware\RequireConfirmed::isFresh(); @endphp

@if ($locked)
  <div class="lockbox">
    <div><strong>Para cambiar datos o la tarjeta, confirma que eres tú</strong><small>Enviaremos un código a {{ $user->email }}.</small></div>
    <a class="btn btn--sm" href="/cuenta/confirmar?next=/app/perfil">Pedir código</a>
  </div>
@endif

@if (request('tarjeta') === 'ok')<div class="flash flash--ok">Tarjeta actualizada.</div>@endif

<section class="card" id="tarjeta">
  <h2 class="h3">Tarjeta de pago</h2>
  <p><span class="cardchip"><svg viewBox="0 0 24 24"><rect x="2.5" y="5.5" width="19" height="13" rx="2.5"/><path d="M2.5 10h19"/></svg>{{ $user->cardLabel() }}{{ $user->card_exp ? ' · '.$user->card_exp : '' }}</span></p>
  @if ($stripeJs && ! $locked)
    <button type="button" class="btn btn--ghost btn--sm mt-s" data-card-open>Cambiar tarjeta</button>
    <div data-stripe="card" data-intent="/app/api/tarjeta" hidden class="mt-s">
      <div class="pe" data-element></div>
      <div class="form-error" data-error role="alert" hidden></div>
      <button type="button" class="btn btn--block" data-submit><span class="spinner"></span><span class="btn__label">Guardar tarjeta</span></button>
      <p class="legal">Las próximas cuotas se cobrarán en esta tarjeta. Si tienes algún cobro pendiente, lo reintentaremos ahora.</p>
    </div>
  @endif
</section>

@if (\App\Support\Terms::available())
<a class="card seclink" href="/condiciones" target="_blank" rel="noopener">
  <span><strong>Condiciones de la escuela</strong><small>@if ($user->terms_accepted_at)Aceptadas el {{ $user->terms_accepted_at->format('d/m/Y') }}.@else Normas, cuotas, bajas y devoluciones.@endif</small></span>
  <span aria-hidden="true">↗</span>
</a>
@endif

<a class="card seclink" href="/cuenta/seguridad">
  <span><strong>Acceso y passkeys</strong><small>Entra con la huella o la cara en lugar de esperar el código.</small></span>
  <span aria-hidden="true">›</span>
</a>

<a class="card seclink instlink" href="#instalar" data-inst-open hidden>
  <span><strong>Instalar la app</strong><small>Tenla en tu pantalla de inicio, como cualquier app.</small></span>
  <span aria-hidden="true">›</span>
</a>

<section class="card">
  <h2 class="h3">Datos de la cuenta</h2>
  <form method="post" action="/app/perfil">
    @csrf
    <fieldset class="bare" @disabled($locked)>
    <label class="field"><span>Email de acceso</span><input type="email" value="{{ $user->email }}" disabled></label>
    <label class="field"><span>Nombre en los recibos</span><input type="text" name="name" value="{{ old('name', $user->name) }}" required maxlength="120"></label>
    <div class="cols">
      <label class="field"><span>Teléfono</span><input type="text" name="phone" value="{{ old('phone', $user->phone) }}" required maxlength="30"></label>
      <label class="field"><span>DNI / NIE</span><input type="text" name="tax_id" value="{{ old('tax_id', $user->tax_id) }}" maxlength="20"></label>
    </div>
    <label class="field"><span>Dirección</span><input type="text" name="address" value="{{ old('address', $user->address) }}" maxlength="190"></label>
    @unless ($locked)<button class="btn" type="submit">Guardar</button>@endunless
    </fieldset>
  </form>
</section>

<section class="card">
  <h2 class="h3">Alumnos de esta cuenta</h2>
  <ul class="keylist mb-0">
    @foreach ($students as $s)
      <li><div><strong>{{ $s->fullName() }}</strong><small>{{ $s->is_self ? 'Tú' : ($s->age() !== null ? $s->age().' años' : '') }} · {{ modality_label($s->modality) }}</small></div><span class="tag tag--{{ $s->status }}">{{ $s->statusLabel() }}</span></li>
    @endforeach
  </ul>
  <a class="btn btn--ghost btn--sm mt-s" href="/inscripcion">+ Apuntar a otro alumno</a>
  <p class="small muted mt-s">Para cambiar de tarifa o darte de baja, escríbenos a <a href="mailto:{{ config('school.business.email') }}">{{ config('school.business.email') }}</a>.</p>
</section>

<form method="post" action="/salir" class="center">@csrf<button class="btn btn--ghost" type="submit">Cerrar sesión</button></form>
@endsection
