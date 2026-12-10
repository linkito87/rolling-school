@extends('layouts.pwa', ['scripts' => ! empty($stripeJs) ? ['pay.js'] : []])

@php
  $name = explode(' ', $user->name ?: '')[0];
  $labels = ['app' => 'La app', 'condiciones' => 'Condiciones', 'tarjeta' => 'Tarjeta'];
  $names = $students->pluck('first_name');
  $list = $names->count() > 1 ? $names->slice(0, -1)->implode(', ').' y '.$names->last() : $names->first();
  $only = $students->count() === 1 && $students->first()->is_self;
@endphp

@section('content')
@if (count($plan) > 1)
  <ol class="steps" aria-label="Pasos">
    @foreach ($plan as $i => $k)
      <li class="{{ $i + 1 < $position ? 'is-done' : ($i + 1 === $position ? 'is-now' : '') }}" @if ($i + 1 === $position) aria-current="step" @endif>
        <span class="steps__n">@if ($i + 1 < $position)@icon('check')@else{{ $i + 1 }}@endif</span>{{ $labels[$k] }}
      </li>
    @endforeach
  </ol>
@endif

@if ($step === 'app')
  <div class="pagehead">
    <h1 class="h1">{{ $name ? 'Hola, '.$name : 'Hola' }}. Esta es la app de la escuela</h1>
    <p>@if ($only)Aquí tienes tus clases, tus recibos y todo lo de tu cuenta.@elseif ($list)Aquí tienes las clases de {{ $list }}, vuestros recibos y todo lo de la cuenta.@else Aquí tienes tus clases, tus recibos y todo lo de tu cuenta.@endif</p>
  </div>

  <ul class="tour">
    <li><span class="tour__ico">@icon('home')</span><div><strong>Inicio</strong><p>Tu próxima clase, siempre arriba, con el día y la hora.</p></div></li>
    <li><span class="tour__ico">@icon('calendar-x')</span><div><strong>Clases</strong><p>Si un día no {{ $only ? 'puedes' : 'podéis' }} venir, avisa con un toque y recupera la clase otro día.</p></div></li>
    <li><span class="tour__ico">@icon('card')</span><div><strong>Pagos</strong><p>Cuotas y recibos. Desde ahí se cambia la forma de pago: mensual, trimestral o anual.</p></div></li>
    <li><span class="tour__ico">@icon('user')</span><div><strong>Mi cuenta</strong><p>Tu tarjeta, tus datos y cómo entras: con un código por email o con tu huella.</p></div></li>
  </ul>

  <form method="post" action="/app/bienvenida/app" class="welcome__go">
    @csrf
    <button class="btn btn--lg btn--block" type="submit">{{ $last ? 'Entrar en la app' : 'Continuar' }}</button>
    @unless ($last)<p class="legal center">{{ in_array('condiciones', $plan, true) ? 'Ahora te pediremos que leas y aceptes las condiciones de la escuela.' : 'Solo queda un paso.' }}</p>@endunless
  </form>

@elseif ($step === 'condiciones')
  <div class="pagehead">
    <h1 class="h1">{{ $renew ? 'Hemos actualizado las condiciones' : 'Lee y acepta las condiciones' }}</h1>
    <p>{{ $renew ? 'Han cambiado desde la última vez que las aceptaste.' : 'Son las normas de la escuela: cuotas, bajas, ausencias y recuperaciones.' }} Hace falta aceptarlas para seguir usando la app.</p>
  </div>

  <form class="card" method="post" action="/app/condiciones">
    @csrf
    <ol class="todo">
      <li><strong>Ábrelas y léelas.</strong> Es un PDF y se abre en otra ventana; después vuelve aquí.</li>
      <li><strong>Marca la casilla</strong> y pulsa el botón.</li>
    </ol>
    @include('partials.terms', ['label' => 'He leído y acepto las condiciones de la escuela y la <a href="'.e(config('school.business.privacy_url')).'" target="_blank" rel="noopener">política de privacidad</a>.'])
    <button class="btn btn--lg btn--block" type="submit">@icon('check'){{ $last ? 'Aceptar y entrar en la app' : 'Aceptar y continuar' }}</button>
  </form>
  <form method="post" action="/salir" class="center">@csrf<button class="link" type="submit">Ahora no, salir</button></form>

@elseif ($step === 'tarjeta')
  <div class="pagehead">
    <h1 class="h1">Guarda tu tarjeta para las cuotas</h1>
    <p>Así las cuotas se cobran solas el día {{ config('school.billing_day') }} y no hay que acordarse de pagar en la escuela.</p>
  </div>

  <div class="card">
    <ul class="facts">
      @if ($debt > 0)
        <li class="is-warn">@icon('euro')<span><strong>Tienes {{ money($debt) }} pendientes.</strong> Al guardar la tarjeta los cobraremos con ella.</span></li>
      @else
        <li>@icon('check')<span><strong>Ahora no se cobra nada.</strong> Solo se guarda para las próximas cuotas.</span></li>
      @endif
      @if ($next)<li>@icon('calendar')<span>El próximo cobro será el <strong>{{ fmt_date($next->next_charge_on) }}</strong>.</span></li>@endif
      <li>@icon('pencil')<span>Puedes cambiarla cuando quieras en Mi cuenta. La guarda Stripe, no la escuela.</span></li>
    </ul>

    @if ($locked)
      <div class="lockbox">
        <div><strong>Antes, confirma que eres tú</strong><small>Te enviamos un código a {{ $user->email }}.</small></div>
        <a class="btn btn--sm" href="/cuenta/confirmar?next=/app/bienvenida">@icon('mail')Pedir código</a>
      </div>
    @else
      <div data-stripe="card" data-intent="/app/api/tarjeta?desde=bienvenida" data-done="/app/bienvenida" data-autostart>
        <div class="pe" data-element></div>
        <div class="form-error" data-error role="alert" hidden></div>
        <button type="button" class="btn btn--lg btn--block" data-submit><span class="spinner"></span><span class="btn__label">Guardar tarjeta</span></button>
      </div>
    @endif
  </div>

  <form method="post" action="/app/bienvenida/tarjeta" class="center">
    @csrf
    <button class="btn btn--ghost" type="submit">Ahora no</button>
    <p class="legal">Sin tarjeta, las cuotas se pagan en la escuela. Podrás añadirla más tarde en Mi cuenta.</p>
  </form>
@endif
@endsection
