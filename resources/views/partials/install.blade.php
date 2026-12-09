@php
  $name = $app === 'monitor' ? 'RS Monitor' : 'Rolling School';
  $what = $app === 'monitor' ? 'la app del monitor' : 'la app';
  $icon = $app === 'monitor' ? 'monitor-192' : 'icon-192';
  $state = request()->cookie('rs_install_'.$app); // installed · hidden
  $share = '<svg class="ico" viewBox="0 0 24 24" aria-hidden="true"><path d="M12 3v12M7.5 7.5 12 3l4.5 4.5"/><path d="M8 10.5H6.5A1.5 1.5 0 0 0 5 12v7.5A1.5 1.5 0 0 0 6.5 21h11a1.5 1.5 0 0 0 1.5-1.5V12a1.5 1.5 0 0 0-1.5-1.5H16"/></svg>';
  $plus = '<svg class="ico" viewBox="0 0 24 24" aria-hidden="true"><rect x="4" y="4" width="16" height="16" rx="3.5"/><path d="M12 8.5v7M8.5 12h7"/></svg>';
  $dots = '<svg class="ico" viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="5.5" r="1.6"/><circle cx="12" cy="12" r="1.6"/><circle cx="12" cy="18.5" r="1.6"/></svg>';
  $more = '<svg class="ico" viewBox="0 0 24 24" aria-hidden="true"><circle cx="5.5" cy="12" r="1.6"/><circle cx="12" cy="12" r="1.6"/><circle cx="18.5" cy="12" r="1.6"/></svg>';
@endphp
<div class="inst" data-inst="{{ $app }}" data-inst-state="{{ $state }}" hidden>
  @unless ($state)
    <div class="inst__bar" role="region" aria-label="Instalar {{ $what }}">
      <img src="/assets/icons/{{ $icon }}.png" alt="" width="44" height="44">
      <div class="inst__txt">
        <strong>Instala {{ $what }}</strong>
        <span>Ábrela desde tu pantalla de inicio, como cualquier app.</span>
      </div>
      <button type="button" class="inst__x" data-inst-later aria-label="Ahora no">×</button>
      <div class="inst__btns">
        <button type="button" class="btn btn--sm" data-inst-go>Cómo instalarla</button>
        <button type="button" class="inst__never" data-inst-never>No volver a mostrar</button>
      </div>
    </div>
  @endunless

  <dialog class="inst__sheet" aria-labelledby="inst-title">
    <div class="inst__head">
      <img src="/assets/icons/{{ $icon }}.png" alt="" width="52" height="52">
      <div><h2 class="h3" id="inst-title">Instala {{ $name }}</h2><p class="muted small">Gratis, sin tienda de apps y en menos de un minuto.</p></div>
    </div>
    <div class="inst__os" role="tablist" aria-label="Tu móvil">
      <button type="button" role="tab" data-inst-os="ios">iPhone / iPad</button>
      <button type="button" role="tab" data-inst-os="android">Android</button>
    </div>

    <div class="inst__steps" data-inst-for="ios" hidden>
      <p class="inst__warn" data-inst-inapp hidden>Estás dentro de otra app (Instagram, WhatsApp…). Primero ábrela en <strong>Safari</strong>: toca {!! $more !!} y «Abrir en Safari».</p>
      <ol>
        <li>Toca el botón <strong>Compartir</strong> {!! $share !!} en la barra de Safari (abajo en iPhone, arriba en iPad). <small>Si no lo ves, toca primero {!! $more !!}.</small></li>
        <li>Desliza y elige <strong>Añadir a pantalla de inicio</strong> {!! $plus !!}.</li>
        <li>Deja activado <strong>Abrir como app web</strong> si aparece y toca <strong>Añadir</strong>.</li>
        <li>Abre <strong>{{ $name }}</strong> desde el icono nuevo de tu pantalla de inicio.</li>
      </ol>
      <p class="muted small">En Chrome para iPhone, el botón Compartir {!! $share !!} está arriba, junto a la dirección.</p>
    </div>

    <div class="inst__steps" data-inst-for="android" hidden>
      <p class="inst__warn" data-inst-inapp hidden>Estás dentro de otra app (Instagram, WhatsApp…). Primero ábrela en <strong>Chrome</strong>: toca {!! $dots !!} y «Abrir en Chrome».</p>
      <button type="button" class="btn inst__now" data-inst-prompt hidden>Instalar ahora</button>
      <ol>
        <li>Toca el menú {!! $dots !!} arriba a la derecha de Chrome.</li>
        <li>Elige <strong>Instalar aplicación</strong> o <strong>Añadir a pantalla de inicio</strong>.</li>
        <li>Confirma con <strong>Instalar</strong>.</li>
        <li>Abre <strong>{{ $name }}</strong> desde el icono nuevo de tu pantalla de inicio.</li>
      </ol>
      <p class="muted small">En Samsung Internet: menú ☰ (abajo) → «Añadir página a» → «Pantalla de inicio».</p>
    </div>

    <div class="inst__foot">
      <button type="button" class="btn btn--ghost" data-inst-close>Entendido</button>
    </div>
  </dialog>
</div>
