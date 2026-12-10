@extends('layouts.pwa', ['scripts' => $stripeJs ? ['pay.js'] : []])

@section('content')
<div class="pagehead"><h1 class="h1">Mi cuenta</h1></div>
@php $locked = ! \App\Http\Middleware\RequireConfirmed::isFresh(); @endphp

@if ($locked)
  <div class="lockbox">
    <div><strong>Para cambiar datos o la tarjeta, confirma que eres tú</strong><small>Enviaremos un código a {{ $user->email }}.</small></div>
    <a class="btn btn--sm" href="/cuenta/confirmar?next=/app/perfil">@icon('mail')Pedir código</a>
  </div>
@endif

@if (request('tarjeta') === 'ok')<div class="flash flash--ok">Tarjeta actualizada.</div>@endif

<section class="card" id="tarjeta">
  <h2 class="h3">Tarjeta de pago</h2>
  <p><span class="cardchip"><svg viewBox="0 0 24 24"><rect x="2.5" y="5.5" width="19" height="13" rx="2.5"/><path d="M2.5 10h19"/></svg>{{ $user->cardLabel() }}{{ $user->card_exp ? ' · '.$user->card_exp : '' }}</span></p>
  @if ($stripeJs && ! $user->hasCard())<p class="small muted">Sin tarjeta, las cuotas se pagan en la escuela. Si la guardas, se cobran solas el día {{ config('school.billing_day') }}.</p>@endif
  @if ($stripeJs && ! $locked)
    <button type="button" class="btn {{ $user->hasCard() ? 'btn--ghost' : '' }} btn--sm mt-s" data-card-open>@icon($user->hasCard() ? 'pencil' : 'plus'){{ $user->hasCard() ? 'Cambiar tarjeta' : 'Añadir tarjeta' }}</button>
    <div data-stripe="card" data-intent="/app/api/tarjeta" hidden class="mt-s">
      <div class="pe" data-element></div>
      <div class="form-error" data-error role="alert" hidden></div>
      <button type="button" class="btn btn--block" data-submit><span class="spinner"></span><span class="btn__label">Guardar tarjeta</span></button>
      <p class="legal">{{ $debt > 0 ? 'Tienes '.money($debt).' pendientes: al guardarla los cobraremos con esta tarjeta.' : 'Ahora no se cobra nada.' }} Las próximas cuotas se cobrarán en esta tarjeta el día {{ config('school.billing_day') }}.</p>
    </div>
  @endif
</section>

<div class="seclinks">
@if (\App\Support\Terms::available())
<a class="card seclink" href="/condiciones" target="_blank" rel="noopener">
  <span class="seclink__ico">@icon('list-check')</span>
  <span><strong>Condiciones de la escuela</strong><small>@if ($user->terms_accepted_at)Aceptadas el {{ $user->terms_accepted_at->format('d/m/Y') }}.@else Normas, cuotas, bajas y devoluciones.@endif</small></span>
  <span aria-hidden="true">›</span>
</a>
@endif
<a class="card seclink" href="/cuenta/seguridad">
  <span class="seclink__ico">@icon('badge')</span>
  <span><strong>Cómo entras en la app</strong><small>Con la huella o la cara, sin esperar el código por email.</small></span>
  <span aria-hidden="true">›</span>
</a>
<a class="card seclink instlink" href="#instalar" data-inst-open hidden>
  <span class="seclink__ico">@icon('download')</span>
  <span><strong>Instalar la app</strong><small>Tenla en tu pantalla de inicio, como cualquier app.</small></span>
  <span aria-hidden="true">›</span>
</a>
</div>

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
    @unless ($locked)<button class="btn" type="submit">@icon('check')Guardar</button>@endunless
    </fieldset>
  </form>
</section>

<section class="card">
  <h2 class="h3">Alumnos de esta cuenta</h2>
  <ul class="people">
    @foreach ($students as $s)
      <li class="{{ wheel_class($loop->index) }}">
        <span class="wheel wheel--sm" aria-hidden="true">{{ initials($s->fullName()) }}</span>
        <div class="people__main"><strong>{{ $s->fullName() }}</strong><small>{{ implode(', ', array_filter([$s->is_self ? 'Tú' : ($s->age() !== null ? $s->age().' años' : null), mb_strtolower(modality_label($s->modality))])) }}</small></div>
        @if ($s->status !== 'active')<span class="tag tag--{{ $s->status }}">{{ $s->statusLabel() }}</span>@endif
      </li>
    @endforeach
  </ul>
  <a class="btn btn--ghost btn--sm" href="/inscripcion">@icon('plus')Apuntar a otro alumno</a>
  <p class="small muted mt-s mb-0">La forma de pago y las bajas se gestionan en <a class="link" href="/app/pagos">Pagos</a>. Para cualquier otra cosa, escríbenos a <a class="link" href="mailto:{{ config('school.business.email') }}">{{ config('school.business.email') }}</a>.</p>
</section>

<form method="post" action="/salir" class="center">@csrf<button class="btn btn--ghost" type="submit">@icon('logout')Salir</button></form>
@endsection
