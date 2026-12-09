@extends('layouts.app', ['bodyClass' => 'is-home'])

@php
$fee = config('school.enrollment_fee_cents');
$biz = config('school.business');
$day = config('school.billing_day');
$img = fn ($f) => rd_asset('img/'.$f);
$modalities = config('school.modalities');
$periodUnit = ['mensual' => 'al mes', 'trimestral' => 'al trimestre', 'anual' => 'al año'];
$periodNote = [
  'mensual' => "Se cobra el día $day de cada mes.",
  'trimestral' => "Por trimestres naturales (enero, abril, julio y octubre). Si empiezas a mitad, pagas solo las semanas que quedan.",
  'anual' => "Del 1 de octubre al 30 de septiembre. Si empiezas a mitad de curso, pagas solo las semanas que quedan.",
];
@endphp

@section('content')
{{-- Portada --}}
<section class="stage">
  <video class="stage__video" autoplay muted loop playsinline preload="metadata"
         poster="{{ $img('pista-poster.webp') }}" data-stage-video aria-hidden="true">
    <source src="{{ $img('pista.mp4') }}" type="video/mp4">
  </video>
  <div class="stage__shade"></div>
  <div class="wrap stage__in">
    <p class="stage__where">Rolling School · Chamartín, Madrid</p>
    <h1 class="stage__title"><span>Ven a</span> <span>patinar</span></h1>
    <p class="stage__lead">Clases de patinaje clásico y en línea para niños y adultos. Aunque no te hayas puesto nunca unos patines.</p>
    <div class="stage__ctas">
      <a class="btn btn--xl btn--go" href="/inscripcion">Empezar inscripción</a>
      <a class="stage__link" href="#precios">Ver precios</a>
    </div>
  </div>
  <button class="stage__pause" type="button" data-stage-toggle aria-pressed="false">
    <span class="sr">Pausar el vídeo</span>
    <svg viewBox="0 0 24 24" aria-hidden="true"><path class="i-pause" d="M8 5v14M16 5v14"/><path class="i-play" d="M7 5l12 7-12 7z"/></svg>
  </button>
</section>

{{-- Cinta en movimiento, como los rótulos de la pista --}}
<div class="ticker" aria-hidden="true">
  <div class="ticker__track">
    @for ($k = 0; $k < 2; $k++)
      <span>Patinaje clásico</span><i></i><span>Patinaje en línea</span><i></i><span>Niños</span><i></i><span>Adultos</span><i></i><span>Desde cero</span><i></i><span>Material incluido</span><i></i>
    @endfor
  </div>
</div>

{{-- Modalidades --}}
<section class="pick" aria-labelledby="modalidades">
  <div class="wrap">
    <h2 id="modalidades" class="big" data-reveal>¿Clásico o en línea?</h2>
    <div class="pick__grid">
      <article class="mcard" data-reveal>
        <div class="mcard__photo"><img src="{{ $img('clasico.webp') }}" srcset="{{ $img('clasico-450.webp') }} 450w, {{ $img('clasico.webp') }} 900w" sizes="(min-width: 760px) 45vw, 100vw" alt="Patines clásicos de cuatro ruedas" loading="lazy" width="900" height="1195"></div>
        <div class="mcard__body">
          <h3 class="mcard__title">Patinaje clásico</h3>
          <p>El patín de cuatro ruedas de toda la vida. Equilibrio, técnica y coreografías con música. Es el mejor para empezar.</p>
          <a class="btn btn--lg btn--block" href="/inscripcion?modalidad=clasico">Inscribirme en clásico</a>
        </div>
      </article>
      <article class="mcard" data-reveal>
        <div class="mcard__photo"><img src="{{ $img('linea.webp') }}" srcset="{{ $img('linea-600.webp') }} 600w, {{ $img('linea.webp') }} 1200w" sizes="(min-width: 760px) 45vw, 100vw" alt="Niñas y niños en una clase de patinaje en línea" loading="lazy" width="1200" height="675"></div>
        <div class="mcard__body">
          <h3 class="mcard__title">Patinaje en línea</h3>
          <p>Ruedas en fila. Más velocidad: aprenderás a frenar, girar y controlar, y luego a hacer trucos.</p>
          <a class="btn btn--lg btn--block" href="/inscripcion?modalidad=linea">Inscribirme en línea</a>
        </div>
      </article>
    </div>
  </div>
</section>

{{-- Cómo empezar --}}
<section class="flow">
  <div class="wrap flow__in">
    <div>
      <h2 class="big" data-reveal>Cómo empezar</h2>
      <ol class="flow__steps">
        <li data-reveal><h3>Te inscribes</h3><p>Aquí mismo. Si vas a apuntar a tus hijos, los añades todos desde tu cuenta.</p></li>
        <li data-reveal><h3>Clase de prueba</h3><p>Vienes un día, te vemos patinar y sabemos en qué nivel empiezas. Los patines y las protecciones los ponemos nosotros.</p></li>
        <li data-reveal><h3>Tu grupo</h3><p>Te decimos día, hora y grupo. Lo tienes todo en la app.</p></li>
        <li data-reveal><h3>Si un día no puedes venir</h3><p>Lo avisas en la app y recuperas la clase en otro grupo.</p></li>
      </ol>
    </div>
    <figure class="flow__photo" data-reveal>
      <img src="{{ $img('clase.webp') }}" srcset="{{ $img('clase-800.webp') }} 800w, {{ $img('clase.webp') }} 1600w" sizes="(min-width: 900px) 45vw, 100vw" alt="Monitora dando clase a un grupo en la pista de Rolling" loading="lazy" width="1600" height="900" data-parallax>
    </figure>
  </div>
</section>

{{-- La pista --}}
<section class="reel" aria-labelledby="la-pista">
  <div class="wrap reel__head">
    <h2 id="la-pista" class="big" data-reveal>La pista</h2>
    <p data-reveal>En el ático de la estación de Chamartín.</p>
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

{{-- Antes de venir --}}
<section class="knows">
  <div class="wrap knows__in">
    <div>
      <h2 class="big" data-reveal>Antes de venir</h2>
      <dl class="knows__list">
        <div data-reveal><dt>Material</dt><dd>Te dejamos patines y protecciones. Tú trae ropa cómoda.</dd></div>
        <div data-reveal><dt>Familias</dt><dd>Si acompañas a tus hijos, puedes quedarte dentro mientras dan la clase.</dd></div>
        <div data-reveal><dt>Curso</dt><dd>De septiembre a junio, con las vacaciones del calendario escolar.</dd></div>
        <div data-reveal><dt>Grupos</dt><dd>Entre 6 y 15 alumnos, por edad y nivel.</dd></div>
      </dl>
    </div>
    <img class="knows__img" data-reveal src="{{ $img('patines-color.webp') }}" srcset="{{ $img('patines-color-600.webp') }} 600w, {{ $img('patines-color.webp') }} 1200w" sizes="(min-width: 900px) 40vw, 100vw" alt="" loading="lazy" width="1200" height="492">
  </div>
</section>

{{-- Precios: eliges y te lleva a la inscripción con el plan puesto --}}
<section class="prices" id="precios" aria-labelledby="precios-t">
  <div class="wrap">
    <h2 id="precios-t" class="big" data-reveal>Precios</h2>
    <form class="planner" action="/inscripcion" method="get" data-planner='@json(['prices' => $prices, 'unit' => $periodUnit, 'note' => $periodNote])'>
      <div class="planner__opts">
        <fieldset class="seg">
          <legend>Modalidad</legend>
          <div class="seg__row">
            @foreach ($modalities as $key => $label)
              <label><input type="radio" name="modalidad" value="{{ $key }}" @checked($loop->first)><span>{{ $label }}</span></label>
            @endforeach
          </div>
        </fieldset>
        <fieldset class="seg">
          <legend>Clases a la semana</legend>
          <div class="seg__row">
            @foreach ([1, 2] as $w)
              <label><input type="radio" name="clases" value="{{ $w }}" @checked($w === 1)><span>{{ $w }} {{ $w === 1 ? 'clase' : 'clases' }}</span></label>
            @endforeach
          </div>
        </fieldset>
        <fieldset class="seg">
          <legend>Forma de pago</legend>
          <div class="seg__row seg__row--3">
            @foreach (config('school.period_labels') as $key => $label)
              <label><input type="radio" name="pago" value="{{ $key }}" @checked($loop->first)><span>{{ $label }}<small data-seg-price="{{ $key }}">{{ isset($prices['clasico'][1][$key]) ? money($prices['clasico'][1][$key]) : '' }}</small></span></label>
            @endforeach
          </div>
        </fieldset>
      </div>
      <div class="planner__out" aria-live="polite">
        <p class="planner__price"><strong data-plan-price>{{ isset($prices['clasico'][1]['mensual']) ? money($prices['clasico'][1]['mensual']) : '—' }}</strong> <span data-plan-unit>al mes</span></p>
        <p class="planner__note" data-plan-note>{{ $periodNote['mensual'] }}</p>
        <p class="planner__fee">Matrícula para nuevos alumnos: {{ money($fee) }}. IVA incluido.</p>
        <button class="btn btn--xl btn--go btn--block" type="submit">Inscribirme</button>
      </div>
    </form>
  </div>
</section>

{{-- Cierre --}}
<section class="finale">
  <img class="finale__bg" src="{{ $img('pista-roja.webp') }}" srcset="{{ $img('pista-roja-800.webp') }} 800w, {{ $img('pista-roja.webp') }} 1600w" sizes="100vw" alt="" loading="lazy" width="1600" height="1066">
  <div class="wrap finale__in">
    <h2 class="finale__title" data-reveal>¿Tienes dudas?</h2>
    <p data-reveal>Llámanos o escríbenos y te ayudamos a elegir grupo.</p>
    <div class="finale__ctas" data-reveal>
      <a class="btn btn--xl btn--go" href="/inscripcion">Empezar inscripción</a>
      <a class="btn btn--lg btn--ghost-light" href="tel:{{ preg_replace('/\s+/', '', $biz['phone'] ?? '') }}">Llamar al {{ $biz['phone'] ?? '' }}</a>
    </div>
    <p class="finale__contact">
      @if (!empty($biz['whatsapp']))<a href="https://wa.me/34{{ preg_replace('/\D/', '', $biz['whatsapp']) }}">WhatsApp {{ $biz['whatsapp'] }}</a>@endif
      <a href="mailto:{{ $biz['email'] ?? '' }}">{{ $biz['email'] ?? '' }}</a>
    </p>
  </div>
</section>
@endsection
