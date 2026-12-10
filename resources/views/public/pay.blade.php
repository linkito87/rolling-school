@extends('layouts.app', ['scripts' => $stripeJs ? ['pay.js'] : []])

@section('content')
<section class="wrap section">
  <div class="paybox">
    @if ($payment->status === 'paid')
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
        <a class="btn btn--lg" href="/app">Abrir mi app</a>
        <p class="legal">Entra con tu email: te enviaremos un código de acceso.</p>
      </div>
    @elseif (in_array($payment->status, ['void', 'refunded'], true))
      <div class="card center">
        <h1 class="h2">Este pago ya no está disponible</h1>
        <p class="muted">Si crees que es un error, escríbenos a {{ config('school.business.email') }}.</p>
      </div>
    @else
      <p class="eyebrow eyebrow--amber">{{ $payment->kind === 'signup' ? 'Último paso' : 'Pago pendiente' }}</p>
      <h1 class="h1">{{ ['signup' => 'Añade tu tarjeta y paga', 'manual' => 'Tienes un pago pendiente'][$payment->kind] ?? 'Paga tu cuota' }}</h1>
      @if ($payment->status === 'failed' && $payment->failure_message)
        <div class="alert alert--ko mt-s"><span class="alert__ico">!</span><div><strong>El último intento falló.</strong><br>{{ $payment->failure_message }}</div></div>
      @endif
      <div class="receipt mt-s">
        <div><span class="muted">Cuenta</span><span>{{ $payment->user->name }} · {{ $payment->user->email }}</span></div>
        @foreach ($payment->items as $item)
          <div><span>{{ $item->description }}</span><span>{{ money($item->amount_cents) }}</span></div>
        @endforeach
        <div class="receipt__total"><span>Total</span><span>{{ money($payment->amount_cents) }}</span></div>
      </div>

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
          <div class="pe" data-element></div>
          <div class="form-error" data-error role="alert" hidden></div>
          <button type="button" class="btn btn--lg btn--block" data-submit disabled><span class="spinner"></span><span class="btn__label">Pagar {{ money($payment->amount_cents) }}</span></button>
          <button type="button" class="btn btn--ghost btn--block" data-retry hidden>Volver a intentarlo</button>
          <p class="legal">Guardaremos la tarjeta de forma segura en Stripe para cobrar las siguientes cuotas el día {{ config('school.billing_day') }}. Puedes cambiarla cuando quieras desde tu app.</p>
        </div>
      @else
        <div class="alert alert--info"><span class="alert__ico">i</span><div>Los pagos con tarjeta aún no están activos. Contacta con la escuela en {{ config('school.business.phone') }} para completar el pago.</div></div>
      @endif
    @endif
  </div>
</section>
@endsection
