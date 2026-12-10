@extends('layouts.app', ['scripts' => ['signup.js']])

@php
$fee = config('school.enrollment_fee_cents');
$cfg = ['prices' => $prices, 'fee' => $fee, 'prorata' => $prorata, 'modalities' => config('school.modalities')];
$q = request()->query();
$preset = array_filter([
  'modality' => array_key_exists($q['modalidad'] ?? '', config('school.modalities')) ? $q['modalidad'] : null,
  'weekly' => in_array($q['clases'] ?? '', ['1', '2'], true) ? $q['clases'] : null,
  'period' => array_key_exists($q['pago'] ?? '', config('school.periods')) ? $q['pago'] : null,
]);
$old = old('students', $preset ? [$preset] : []);
@endphp

@section('content')
<section class="banner">
  <img class="banner__bg" src="{{ rd_asset('img/clase.webp') }}" srcset="{{ rd_asset('img/clase-800.webp') }} 800w, {{ rd_asset('img/clase.webp') }} 1600w" sizes="100vw" alt="" width="1600" height="900">
  <div class="wrap">
    <p class="banner__kicker">Inscripción curso {{ today()->month >= 7 ? today()->year : today()->year - 1 }}–{{ today()->month >= 7 ? today()->year + 1 : today()->year }}</p>
    <h1 class="h1">Empieza a patinar</h1>
    <p class="lead">Tus datos, los de cada alumno y el pago. Cuando esté hecho, te avisamos de tu clase de prueba.</p>
  </div>
</section>
<section class="wrap section">
  <form method="post" action="/inscripcion" class="signup" data-track="begin_checkout" data-signup='@json($cfg)'>
    @csrf
    <div>
      <section class="stepcard">
        <div class="stepcard__head"><span class="stepcard__n">1</span><div><h2 class="h3 mb-0">Tu cuenta</h2><p class="muted small">Quien paga y entra en la app. Si apuntas a un menor, pon tus datos.</p></div></div>
        @if ($me)
          <div class="as-user">Inscribiendo como <strong>{{ $me->email }}</strong></div>
        @endif
        <div class="cols">
          <label class="field"><span>Nombre y apellidos</span><input type="text" name="name" value="{{ old('name', $me?->name) }}" required maxlength="120" autocomplete="name"></label>
          @unless ($me)
            <label class="field"><span>Email</span><input type="email" name="email" value="{{ old('email') }}" required maxlength="190" autocomplete="email" inputmode="email"></label>
          @endunless
          <label class="field"><span>Teléfono</span><input type="text" name="phone" value="{{ old('phone', $me?->phone) }}" required maxlength="30" autocomplete="tel" inputmode="tel"></label>
          <label class="field"><span>DNI / NIE <small>para los recibos</small></span><input type="text" name="tax_id" value="{{ old('tax_id', $me?->tax_id) }}" maxlength="20"></label>
        </div>
        <label class="field"><span>Dirección <small>opcional</small></span><input type="text" name="address" value="{{ old('address', $me?->address) }}" maxlength="190" autocomplete="street-address"></label>
      </section>

      <section class="stepcard">
        <div class="stepcard__head"><span class="stepcard__n">2</span><div><h2 class="h3 mb-0">Alumnos</h2><p class="muted small">Puedes apuntarte tú, a tus hijos o a ambos.</p></div></div>
        <div data-students>
          @foreach ($old as $i => $s)
            @include('public._kid', ['i' => $i, 's' => $s])
          @endforeach
        </div>
        <button type="button" class="btn btn--ghost btn--block" data-add>+ Añadir otro alumno</button>
      </section>

      <section class="stepcard">
        <div class="stepcard__head"><span class="stepcard__n">3</span><h2 class="h3 mb-0">Condiciones</h2></div>
        @include('partials.terms', ['label' => 'He leído y acepto las condiciones de la escuela y la <a href="'.e(config('school.business.privacy_url')).'" target="_blank" rel="noopener">política de privacidad</a>, y autorizo el cobro de las cuotas el día '.(int) config('school.billing_day').' en la tarjeta que añada.'])
        <label class="check"><input type="checkbox" name="image_consent" value="1" @checked(old('image_consent'))><span>Autorizo el uso de imágenes de las clases en las redes de Rolling Dance <small class="muted">(opcional)</small>.</span></label>
      </section>
    </div>

    <aside class="signup__aside">
      <div class="sum" data-summary>
        <h2 class="h3">Resumen</h2>
        <div data-lines></div>
        <details class="promo" @if (old('discount_code')) open @endif>
          <summary>¿Tienes un código de descuento?</summary>
          <div class="promo__row">
            <input type="text" name="discount_code" value="{{ old('discount_code') }}" maxlength="40" autocomplete="off" autocapitalize="characters" spellcheck="false" placeholder="Escríbelo aquí" aria-label="Código de descuento" data-code>
            <button type="button" class="btn btn--ghost btn--sm" data-code-apply>Aplicar</button>
          </div>
          <p class="promo__msg" data-code-msg role="status" hidden></p>
        </details>
        <div class="total"><span>Hoy pagas</span><strong data-total>—</strong></div>
        <button class="btn btn--lg btn--block" type="submit"><span class="spinner"></span><span class="btn__label">Continuar al pago</span></button>
        <p class="legal">Hoy pagas solo las semanas que quedan hasta el siguiente cobro. Después, la cuota se cobra en la misma tarjeta el día {{ config('school.billing_day') }} del mes, del trimestre o de octubre, según la forma de pago.</p>
      </div>
    </aside>
  </form>
</section>

<template id="student-tpl">
  @include('public._kid', ['i' => '__i__', 's' => []])
</template>
@endsection
