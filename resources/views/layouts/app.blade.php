@php $u = auth()->user(); $biz = config('school.business'); $an = config('school.analytics'); $tracking = !empty($an['gtm']) || !empty($an['ga4']) || !empty($an['meta_pixel']); @endphp
<!doctype html>
<html lang="es">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<title>{{ $title ?? 'Escuela' }} · Rolling School</title>
<meta name="description" content="Escuela de patinaje clásico y en línea de Rolling Dance en Madrid. Inscríbete, haz tu clase de prueba y empieza a patinar.">
<meta name="theme-color" content="#0a0000">
<meta name="csrf" content="{{ csrf_token() }}">
<link rel="preload" href="/assets/fonts/antonio-latin-700-normal.woff2" as="font" type="font/woff2" crossorigin>
<link rel="stylesheet" href="{{ rd_asset('app.css') }}">
<link rel="stylesheet" href="{{ rd_asset('school.css') }}">
<link rel="icon" href="/assets/favicon.svg" type="image/svg+xml">
</head>
<body class="{{ $bodyClass ?? '' }}">
<a class="skip" href="#contenido">Saltar al contenido</a>
<header class="top">
  <div class="wrap top__in">
    <a class="brand" href="/" aria-label="Rolling School · Inicio">
      <img class="brand__logo" src="{{ rd_asset('logo-school.svg') }}" alt="Rolling School" width="164" height="110">
    </a>
    <nav class="top__nav" aria-label="Principal">
      <a href="/#precios" class="hide-sm">Precios</a>
      @if ($u)
        @if ($u->isAdmin())<a href="/admin">Admin</a>@elseif ($u->isMonitor())<a href="/monitor">Monitor</a>@endif
        <a class="btn btn--sm" href="/app">Mi app</a>
      @else
        <a href="/entrar">Entrar</a>
        <a class="btn btn--sm" href="/inscripcion">Inscríbete</a>
      @endif
    </nav>
  </div>
</header>

<main id="contenido">
  @unless ($flashInCard ?? false)
  <div class="wrap">@include('partials.flash')</div>
  @endunless
  @yield('content')
</main>

<footer class="foot">
  <div class="wrap foot__in">
    <div>
      <div class="brand brand--foot"><img class="brand__logo brand__logo--lg" src="{{ rd_asset('logo-school.svg') }}" alt="Rolling School" width="164" height="110"></div>
      <p>{{ $biz['address'] ?? '' }}</p>
      <p><a href="tel:{{ preg_replace('/\s+/', '', $biz['phone'] ?? '') }}">{{ $biz['phone'] ?? '' }}</a> · <a href="mailto:{{ $biz['email'] ?? '' }}">{{ $biz['email'] ?? '' }}</a></p>
    </div>
    <nav class="foot__links" aria-label="Legal">
      <a href="{{ $biz['website'] ?? '#' }}">rollingdance.com</a>
      <a href="{{ $biz['terms_url'] ?? '#' }}">Aviso legal</a>
      <a href="{{ $biz['privacy_url'] ?? '#' }}">Privacidad</a>
      @if (!empty($biz['cookies_url']))<a href="{{ $biz['cookies_url'] }}">Cookies</a>@endif
      @if ($tracking && !empty($an['consent']))<a href="#" data-cookie-prefs hidden>Preferencias de cookies</a>@endif
    </nav>
  </div>
</footer>
<script src="{{ rd_asset('app.js') }}" defer></script>
@if ($tracking)<script src="{{ rd_asset('consent.js') }}" defer data-analytics data-gtm="{{ $an['gtm'] }}" data-ga4="{{ $an['ga4'] }}" data-pixel="{{ $an['meta_pixel'] }}" data-consent="{{ !empty($an['consent']) ? '1' : '0' }}" data-policy="{{ $biz['cookies_url'] ?: ($biz['privacy_url'] ?? '') }}"></script>@endif
@if (!empty($stripeJs))<script src="https://js.stripe.com/v3/" defer></script>@endif
@foreach (($scripts ?? []) as $s)<script src="{{ rd_asset($s) }}" defer></script>@endforeach
</body>
</html>
