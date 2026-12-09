@extends('layouts.app', ['bodyClass' => 'is-home'])

@php
$per = ['mensual' => 'mes', 'trimestral' => 'trimestre', 'anual' => 'año'];
$fee = config('school.enrollment_fee_cents');
$biz = config('school.business');
$img = fn ($f) => rd_asset('img/'.$f);
@endphp

@section('content')
{{-- Portada: la pista en movimiento --}}
<section class="stage">
  <video class="stage__video" autoplay muted loop playsinline preload="metadata"
         poster="{{ $img('pista-poster.webp') }}" data-stage-video aria-hidden="true">
    <source src="{{ $img('pista.mp4') }}" type="video/mp4">
  </video>
  <div class="stage__shade"></div>
  <div class="wrap stage__in">
    <p class="stage__where">Rolling School · Estación de Chamartín, Madrid</p>
    <h1 class="stage__title">Aprende<br>a patinar<br>en Rolling</h1>
    <p class="stage__lead">Clases de patinaje clásico y en línea para niños y adultos, de iniciación a avanzado, en la pista de Rolling Dance.</p>
    <div class="stage__ctas">
      <a class="btn btn--lg" href="/inscripcion">Inscríbete</a>
      <a class="btn btn--lg btn--ghost-light" href="/entrar">Ya soy alumno</a>
    </div>
  </div>
  <button class="stage__pause" type="button" data-stage-toggle aria-pressed="false">
    <span class="sr">Pausar el vídeo</span>
    <svg viewBox="0 0 24 24" aria-hidden="true"><path class="i-pause" d="M8 5v14M16 5v14"/><path class="i-play" d="M7 5l12 7-12 7z"/></svg>
  </button>
  <ul class="stage__facts wrap" aria-label="La escuela en datos">
    <li><b>14</b><span>clases a la semana</span></li>
    <li><b>6–15</b><span>alumnos por grupo</span></li>
    <li><b>0 €</b><span>en material: patines y protecciones incluidos</span></li>
  </ul>
</section>

{{-- Modalidades --}}
<section class="modes2" aria-labelledby="modalidades">
  <h2 id="modalidades" class="sr">Modalidades</h2>
  <a class="tile" href="/inscripcion">
    <img src="{{ $img('clasico.webp') }}" srcset="{{ $img('clasico-450.webp') }} 450w, {{ $img('clasico.webp') }} 900w" sizes="(min-width: 760px) 50vw, 100vw" alt="Patines clásicos de cuatro ruedas" loading="lazy" width="900" height="1195" class="tile__img tile__img--top">
    <div class="tile__body">
      <h3 class="tile__title">Patinaje clásico</h3>
      <p>Patín de cuatro ruedas. Equilibrio, técnica y coreografía al ritmo de la pista. Ideal para empezar desde cero.</p>
      <span class="tile__go">Apúntate</span>
    </div>
  </a>
  <a class="tile" href="/inscripcion">
    <img src="{{ $img('linea.webp') }}" srcset="{{ $img('linea-600.webp') }} 600w, {{ $img('linea.webp') }} 1200w" sizes="(min-width: 760px) 50vw, 100vw" alt="Niñas y niños en una clase de patinaje en línea" loading="lazy" width="1200" height="675" class="tile__img">
    <div class="tile__body">
      <h3 class="tile__title">Patinaje en línea</h3>
      <p>Ruedas en línea. Velocidad, control, frenadas y trucos con seguridad, de iniciación a avanzado.</p>
      <span class="tile__go">Apúntate</span>
    </div>
  </a>
</section>

{{-- Cómo funciona: es una secuencia real, por eso va numerada --}}
<section class="flow">
  <div class="wrap flow__in">
    <div>
      <h2 class="h1 flow__title">De la inscripción a la pista</h2>
      <ol class="flow__steps">
        <li><h3>Inscríbete online</h3><p>Elige modalidad, clases por semana y forma de pago. Desde la misma cuenta puedes apuntar a tus hijos.</p></li>
        <li><h3>Haz la clase de prueba</h3><p>Te reservamos una clase para ver tu nivel. No necesitas traer nada: te dejamos patines y protecciones.</p></li>
        <li><h3>Recibe tu grupo</h3><p>Te asignamos día, hora y nivel. Lo tienes todo en la app: clases, pagos y recibos.</p></li>
        <li><h3>Recupera si faltas</h3><p>Avisa desde la app (hasta {{ config('school.cancel_limit_per_month') }} clases al mes) y recupera la clase en otro grupo durante el mes siguiente.</p></li>
      </ol>
    </div>
    <figure class="flow__photo">
      <img src="{{ $img('clase.webp') }}" srcset="{{ $img('clase-800.webp') }} 800w, {{ $img('clase.webp') }} 1600w" sizes="(min-width: 900px) 45vw, 100vw" alt="Monitora dando clase a un grupo en la pista de Rolling" loading="lazy" width="1600" height="900">
    </figure>
  </div>
</section>

{{-- Galería: se desliza con el dedo o con las flechas --}}
<section class="reel" aria-labelledby="la-pista">
  <div class="wrap reel__head">
    <h2 id="la-pista" class="h1">La pista</h2>
    <p>Parqué, luces y música en el ático de la estación de Chamartín.</p>
    <div class="reel__nav">
      <button type="button" class="reel__btn" data-reel="-1" aria-label="Foto anterior"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M15 5l-7 7 7 7"/></svg></button>
      <button type="button" class="reel__btn" data-reel="1" aria-label="Foto siguiente"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M9 5l7 7-7 7"/></svg></button>
    </div>
  </div>
  <div class="reel__track" data-reel-track tabindex="0" aria-label="Fotos de la pista">
    @foreach ([
      ['g-pista-1', 'Patinador en línea frente al neón de Rolling'],
      ['g-pista-2', 'Patinadoras con luces moradas en la pista'],
      ['g-pista-3', 'Grupo patinando bajo la bóveda de día'],
      ['g-pista-4', 'La pista vacía con la bola de espejos'],
      ['g-pista-5', 'Patinadores en la pista iluminada en rojo'],
      ['g-pista-6', 'Noche de patinaje con luces de colores'],
      ['g-pista-7', 'La bóveda de la pista de noche'],
    ] as [$f, $alt])
      <figure class="reel__item"><img src="{{ $img($f.'.webp') }}" alt="{{ $alt }}" loading="lazy" width="900" height="600"></figure>
    @endforeach
  </div>
</section>

{{-- Lo práctico --}}
<section class="knows">
  <div class="wrap knows__in">
    <div class="knows__text">
      <h2 class="h1">Lo que tienes que saber</h2>
      <dl class="knows__list">
        <div><dt>Material</dt><dd>Patines y protecciones incluidos, sin coste. Ven con ropa deportiva.</dd></div>
        <div><dt>Familias</dt><dd>Las madres y padres pueden quedarse dentro de Rolling durante la clase.</dd></div>
        <div><dt>Curso</dt><dd>Como el año escolar: de mediados de septiembre a mediados de junio.</dd></div>
        <div><dt>Grupos</dt><dd>Por modalidad, edad y nivel, de 6 a 15 alumnos.</dd></div>
      </dl>
    </div>
    <img class="knows__img" src="{{ $img('patines-color.webp') }}" srcset="{{ $img('patines-color-600.webp') }} 600w, {{ $img('patines-color.webp') }} 1200w" sizes="(min-width: 900px) 40vw, 100vw" alt="" loading="lazy" width="1200" height="492">
  </div>
</section>

{{-- Tarifas --}}
<section class="pricing" id="tarifas">
  <div class="wrap">
    <div class="pricing__head">
      <h2 class="h1">Tarifas</h2>
      <div class="pricetabs" role="tablist" data-pricetabs aria-label="Modalidad">
        @foreach (config('school.modalities') as $key => $label)
          <button type="button" role="tab" data-mod="{{ $key }}" aria-selected="{{ $loop->first ? 'true' : 'false' }}">{{ $label }}</button>
        @endforeach
      </div>
    </div>
    @foreach (config('school.modalities') as $key => $label)
      <div class="plans" data-mod-panel="{{ $key }}" @unless($loop->first) hidden @endunless>
        @foreach ([1, 2] as $w)
          @php $p = $prices[$key][$w] ?? []; @endphp
          <article class="plan {{ $w === 2 ? 'plan--hot' : '' }}">
            <h3 class="plan__name">{{ $w }} {{ $w === 1 ? 'clase' : 'clases' }} a la semana</h3>
            <p class="plan__price">{{ isset($p['mensual']) ? money($p['mensual']) : '—' }}<small>al mes</small></p>
            <ul class="plan__list">
              @foreach (['trimestral', 'anual'] as $period)
                <li><span>Pago {{ mb_strtolower(period_label($period)) }}</span><strong>{{ isset($p[$period]) ? money($p[$period]) : '—' }} / {{ $per[$period] }}</strong></li>
              @endforeach
            </ul>
            <a class="btn btn--block {{ $w === 2 ? '' : 'btn--ghost-light' }}" href="/inscripcion">Elegir {{ $w }} {{ $w === 1 ? 'clase' : 'clases' }}</a>
          </article>
        @endforeach
      </div>
    @endforeach
    <p class="fineprint">IVA incluido. Matrícula para nuevos alumnos: {{ money($fee) }}. Las cuotas se cobran automáticamente el día {{ config('school.billing_day') }} de cada mes. Si empiezas a mitad de mes, solo pagas las semanas que quedan.</p>
  </div>
</section>

{{-- Cierre --}}
<section class="finale">
  <img class="finale__bg" src="{{ $img('pista-roja.webp') }}" srcset="{{ $img('pista-roja-800.webp') }} 800w, {{ $img('pista-roja.webp') }} 1600w" sizes="100vw" alt="" loading="lazy" width="1600" height="1066">
  <div class="wrap finale__in">
    <h2 class="finale__title">¿Te vemos en la pista?</h2>
    <p>Si tienes dudas sobre el nivel o el grupo, escríbenos o llámanos.</p>
    <div class="finale__ctas">
      <a class="btn btn--lg" href="/inscripcion">Inscríbete</a>
      <a class="btn btn--lg btn--ghost-light" href="tel:{{ preg_replace('/\s+/', '', $biz['phone'] ?? '') }}">Llamar al {{ $biz['phone'] ?? '' }}</a>
    </div>
    <p class="finale__contact">
      @if (!empty($biz['whatsapp']))<a href="https://wa.me/34{{ preg_replace('/\D/', '', $biz['whatsapp']) }}">WhatsApp {{ $biz['whatsapp'] }}</a>@endif
      <a href="mailto:{{ $biz['email'] ?? '' }}">{{ $biz['email'] ?? '' }}</a>
    </p>
  </div>
</section>
@endsection
