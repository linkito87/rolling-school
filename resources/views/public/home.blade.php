@extends('layouts.app')

@php
$per = ['mensual' => 'mes', 'trimestral' => 'trimestre', 'anual' => 'año'];
$fee = config('school.enrollment_fee_cents');
@endphp

@section('content')
<section class="hero hero--school">
  <div class="hero__in">
    <div>
      <span class="hero__kicker">Escuela de patinaje · Madrid</span>
      <h1 class="hero__title">Aprende a <em>patinar</em> sobre ruedas</h1>
      <p class="hero__lead">Clases de patinaje clásico y en línea para todas las edades y niveles en Rolling Dance. Empieza con una clase de prueba y te colocamos en el grupo que te toca.</p>
      <div class="hero__ctas">
        <a class="btn btn--lg" href="/inscripcion">Inscríbete</a>
        <a class="btn btn--lg btn--ghost-light" href="/entrar">Ya soy alumno</a>
      </div>
    </div>
    <div class="wheel" aria-hidden="true">
      <svg viewBox="0 0 200 200"><circle cx="100" cy="100" r="92" fill="#F2A900" stroke="#fff" stroke-width="4"/><circle cx="100" cy="100" r="62" fill="#0A0000"/><circle cx="100" cy="100" r="22" fill="#F2A900"/><g stroke="#F2A900" stroke-width="6" stroke-linecap="round"><path d="M100 46v22M100 132v22M46 100h22M132 100h22M62 62l15 15M123 123l15 15M62 138l15-15M123 77l15-15"/></g><circle cx="100" cy="100" r="8" fill="#0A0000"/></svg>
    </div>
  </div>
  <div class="hero__stripes"></div>
</section>

<section class="wrap section">
  <div class="section__head">
    <p class="eyebrow">Modalidades</p>
    <h2 class="h2">Dos formas de rodar</h2>
  </div>
  <div class="modes">
    <article class="mode">
      <div class="mode__icon"><svg viewBox="0 0 40 40"><path d="M8 8h10l2 14h10a4 4 0 0 1 4 4v2H8z"/><circle cx="12" cy="33" r="3"/><circle cx="29" cy="33" r="3"/></svg></div>
      <h3 class="h3">Patinaje clásico</h3>
      <p class="muted">Patín de cuatro ruedas. Equilibrio, técnica y coreografía al ritmo de la pista. Ideal para empezar desde cero.</p>
    </article>
    <article class="mode">
      <div class="mode__icon"><svg viewBox="0 0 40 40"><path d="M8 6h10l2 16h10a4 4 0 0 1 4 4v2H8z"/><circle cx="10" cy="33" r="2.5"/><circle cx="17" cy="33" r="2.5"/><circle cx="24" cy="33" r="2.5"/><circle cx="31" cy="33" r="2.5"/></svg></div>
      <h3 class="h3">Patinaje en línea</h3>
      <p class="muted">Ruedas en línea. Velocidad, control, frenadas y trucos con seguridad, de iniciación a avanzado.</p>
    </article>
  </div>
</section>

<section class="how">
  <div class="wrap">
    <p class="eyebrow">Cómo funciona</p>
    <h2 class="h2">De la inscripción a la pista</h2>
    <ol class="steps">
      <li><span class="steps__n">1</span><h3>Inscríbete</h3><p>Elige modalidad, clases por semana y forma de pago. Puedes apuntar a tus hijos desde la misma cuenta.</p></li>
      <li><span class="steps__n">2</span><h3>Clase de prueba</h3><p>Te reservamos una clase de prueba para conocer tu nivel.</p></li>
      <li><span class="steps__n">3</span><h3>Tu grupo</h3><p>Te asignamos día, hora y nivel. Lo verás todo en tu app.</p></li>
      <li><span class="steps__n">4</span><h3>¿No puedes ir?</h3><p>Avisa desde la app (hasta {{ config('school.cancel_limit_per_month') }} clases al mes) y recupérala en otra clase durante el mes siguiente.</p></li>
    </ol>
  </div>
</section>

<section class="pricing" id="tarifas">
  <div class="wrap">
    <p class="eyebrow">Tarifas</p>
    <h2 class="h2">Elige tu ritmo</h2>
    <div class="pricetabs" role="tablist" data-pricetabs>
      @foreach (config('school.modalities') as $key => $label)
        <button type="button" role="tab" data-mod="{{ $key }}" aria-selected="{{ $loop->first ? 'true' : 'false' }}">{{ $label }}</button>
      @endforeach
    </div>
    @foreach (config('school.modalities') as $key => $label)
      <div class="plans" data-mod-panel="{{ $key }}" @unless($loop->first) hidden @endunless>
        @foreach ([1, 2] as $w)
          @php $p = $prices[$key][$w] ?? []; @endphp
          <article class="plan {{ $w === 2 ? 'plan--hot' : '' }}">
            <h3 class="plan__name">{{ $w }} {{ $w === 1 ? 'clase' : 'clases' }} a la semana</h3>
            <p class="plan__price">{{ isset($p['mensual']) ? money($p['mensual']) : '—' }} <small>/ mes</small></p>
            <ul class="plan__list">
              @foreach (['trimestral', 'anual'] as $period)
                <li><span>Pago {{ mb_strtolower(period_label($period)) }}</span><strong>{{ isset($p[$period]) ? money($p[$period]) : '—' }} / {{ $per[$period] }}</strong></li>
              @endforeach
            </ul>
          </article>
        @endforeach
      </div>
    @endforeach
    <p class="fineprint">Matrícula: {{ money($fee) }}. Las cuotas se cobran automáticamente el día {{ config('school.billing_day') }}. Si empiezas a mitad de mes, solo pagas las semanas que quedan.</p>
    <p class="mt"><a class="btn btn--lg" href="/inscripcion">Quiero inscribirme</a></p>
  </div>
</section>
@endsection
