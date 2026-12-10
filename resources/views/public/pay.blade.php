@extends('layouts.app', ['scripts' => $stripeJs ? ['pay.js'] : []])

@section('content')
@php
  $open = $payment->isOpen();
  $names = $payment->items->map(fn ($i) => $i->student?->first_name)->filter()->unique()->values();
  $who = $names->count() > 1 ? $names->slice(0, -1)->join(', ').' y '.$names->last() : ($names->first() ?? '');
  $lead = [
      'signup' => 'Es lo único que falta para completar la inscripción'.($who ? ' de '.$who : '').'.',
      'manual' => 'La escuela te ha pasado este cobro. Puedes pagarlo aquí con tarjeta.',
  ][$payment->kind] ?? 'Puedes pagarla aquí con tarjeta.';
@endphp
<section class="wrap section">
  @if ($payment->status === 'paid')
    <div class="checkout checkout--one">
      <div class="card center" data-track="{{ $payment->kind === 'signup' ? 'purchase' : 'payment' }}" data-track-id="{{ $payment->number }}" data-track-value="{{ number_format($payment->amount_cents / 100, 2, '.', '') }}">
        <div class="okmark"><svg viewBox="0 0 24 24"><path d="M5 12.5 10 17 19 7"/></svg></div>
        <h1 class="h2">{{ $payment->kind === 'signup' ? '¡Inscripción completada!' : '¡Pago recibido!' }}</h1>
        <p class="lead muted">Te hemos enviado el recibo {{ $payment->number }} a {{ $payment->user->email }}.</p>
        @if ($payment->kind === 'signup')
          <ol class="steps-mini" style="text-align:left">
            <li><i>1</i><span>Te reservamos una <strong>clase de prueba</strong> y te avisamos por email.</span></li>
            <li><i>2</i><span>Después te asignamos tu <strong>nivel y clase fija</strong>.</span></li>
            <li><i>3</i><span>Lo verás todo en tu app: clases, avisos, recuperaciones y recibos.</span></li>
          </ol>
        @endif
        <a class="btn btn--lg checkout__go" href="/app">Abrir mi app</a>
        <p class="legal">Entra con tu email: te enviaremos un código de acceso.</p>
      </div>
    </div>
  @elseif (! $open)
    <div class="checkout checkout--one">
      <div class="card center">
        <h1 class="h2">Este pago ya no está disponible</h1>
        <p class="lead muted">Si crees que es un error, escríbenos a <a href="mailto:{{ config('school.business.email') }}">{{ config('school.business.email') }}</a>.</p>
      </div>
    </div>
  @else
    <div class="checkout">
      <div class="checkout__what">
        <p class="eyebrow eyebrow--amber">{{ $payment->kind === 'signup' ? 'Último paso' : 'Pago pendiente' }}</p>
        <h1 class="h1">{{ ['signup' => 'Añade tu tarjeta y paga', 'manual' => 'Tienes un pago pendiente'][$payment->kind] ?? 'Paga tu cuota' }}</h1>
        <p class="lead muted">{{ $lead }}</p>
        @if ($payment->status === 'failed' && $payment->failure_message)
          <div class="alert alert--ko"><span class="alert__ico">!</span><div><strong>El último intento falló.</strong><br>{{ $payment->failure_message }}</div></div>
        @endif
        <div class="bill">
          <h2 class="bill__title">Qué vas a pagar</h2>
          <ul class="bill__lines">
            @foreach ($payment->items as $item)
              @php [$what, $detail] = array_pad(explode(' · ', $item->description, 2), 2, null); @endphp
              <li><span><strong>{{ $what }}</strong>@if ($detail)<small>{{ $detail }}</small>@endif</span><b>{{ money($item->amount_cents) }}</b></li>
            @endforeach
          </ul>
          <p class="bill__total"><span>Total</span><strong>{{ money($payment->amount_cents) }}</strong></p>
          <p class="bill__who">Cuenta de {{ $payment->user->name }} · {{ $payment->user->email }}</p>
        </div>
      </div>

      <div class="checkout__how">
        @if ($needsTerms)
          <form class="card" method="post" action="/pago/{{ $payment->token }}/condiciones">
            @csrf
            <h2 class="h3">Antes de pagar</h2>
            <p class="muted">Lee las condiciones de la escuela y acéptalas para continuar.</p>
            @include('partials.terms', ['label' => 'He leído y acepto las condiciones de la escuela y la <a href="'.e(config('school.business.privacy_url')).'" target="_blank" rel="noopener">política de privacidad</a>.'])
            <button class="btn btn--lg btn--block" type="submit">Continuar al pago</button>
          </form>
        @elseif (request('vuelta'))
          <div class="card center" data-pay-poll="/api/pago/{{ $payment->token }}">
            <div class="spinner spinner--big"></div>
            <p><strong>Confirmando el pago…</strong></p>
            <p class="muted" data-poll-late hidden>Está tardando más de lo normal. Si el banco ha confirmado el cargo, recibirás el recibo por email en unos minutos.</p>
          </div>
        @elseif ($stripeJs)
          <div class="card" data-stripe="pay" data-intent="/api/pago/{{ $payment->token }}/intent">
            <div class="checkout__cardhead">
              <h2 class="h3">Paga con tarjeta</h2>
              <span class="checkout__safe">@icon('lock') Pago seguro con Stripe</span>
            </div>
            <div class="pe" data-element></div>
            <div class="form-error" data-error role="alert" hidden></div>
            <button type="button" class="btn btn--lg btn--block" data-submit disabled><span class="spinner"></span><span class="btn__label">Pagar {{ money($payment->amount_cents) }}</span></button>
            <button type="button" class="btn btn--ghost btn--block" data-retry hidden>Volver a intentarlo</button>
            <p class="legal">Guardaremos la tarjeta de forma segura en Stripe para cobrar las siguientes cuotas el día {{ config('school.billing_day') }}. Puedes cambiarla cuando quieras desde tu app.</p>
          </div>
        @else
          <div class="alert alert--info"><span class="alert__ico">i</span><div><strong>Los pagos con tarjeta aún no están activos.</strong><br>Llama a la escuela al {{ config('school.business.phone') }} para completar el pago.</div></div>
        @endif
      </div>
    </div>
  @endif
</section>
@endsection
