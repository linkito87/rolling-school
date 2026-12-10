@php
$u = auth()->user();
$pwa = $pwa ?? 'app'; // app (alumno) · monitor
$tabs = $pwa === 'monitor'
  ? ['/monitor' => ['Clases', 'cal'], '/cuenta/seguridad' => ['Mi cuenta', 'user']]
  : ['/app' => ['Inicio', 'home'], '/app/clases' => ['Clases', 'cal'], '/app/pagos' => ['Pagos', 'card'], '/app/perfil' => ['Mi cuenta', 'user']];
$path = '/'.trim(request()->path(), '/');
$active = fn ($href) => $href === $path || ($href !== '/app' && $href !== '/monitor' && str_starts_with($path, $href)) || ($href === '/app/clases' && str_starts_with($path, '/app/recuperar')) || ($href === '/app/pagos' && (str_starts_with($path, '/app/pago/') || str_starts_with($path, '/app/baja'))) || (in_array($href, ['/app/perfil', '/cuenta/seguridad'], true) && str_starts_with($path, '/cuenta'));
$icons = [
  'home' => '<path d="M3 11.5 12 4l9 7.5M5.5 10v9.5h13V10"/><path d="M10 19.5v-5h4v5"/>',
  'cal' => '<rect x="3.5" y="5" width="17" height="15" rx="2.5"/><path d="M3.5 10h17M8 3v4M16 3v4"/>',
  'card' => '<rect x="2.5" y="5.5" width="19" height="13" rx="2.5"/><path d="M2.5 10h19M6.5 15h4"/>',
  'user' => '<circle cx="12" cy="8.5" r="4"/><path d="M4.5 20c1.2-3.8 4-5.5 7.5-5.5s6.3 1.7 7.5 5.5"/>',
];
@endphp
<!doctype html>
<html lang="es">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="robots" content="noindex">
<title>{{ $title ?? 'App' }} · Rolling School</title>
<meta name="theme-color" content="#17140F">
<meta name="csrf" content="{{ csrf_token() }}">
<link rel="manifest" href="/{{ $pwa === 'monitor' ? 'monitor' : 'app' }}.webmanifest">
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
<meta name="apple-mobile-web-app-title" content="{{ $pwa === 'monitor' ? 'RS Monitor' : 'Rolling School' }}">
<link rel="apple-touch-icon" href="/assets/icons/{{ $pwa === 'monitor' ? 'monitor' : 'icon' }}-180.png">
<link rel="preload" href="/assets/fonts/antonio-latin-700-normal.woff2" as="font" type="font/woff2" crossorigin>
<link rel="stylesheet" href="{{ rd_asset('app.css') }}">
<link rel="stylesheet" href="{{ rd_asset('school.css') }}">
<link rel="preload" href="/assets/fonts/figtree-latin-wght-normal.woff2" as="font" type="font/woff2" crossorigin>
<link rel="stylesheet" href="{{ rd_asset('light.css') }}">
<link rel="icon" href="/assets/favicon.svg" type="image/svg+xml">
</head>
<body class="pwa pwa--light pwa--{{ $pwa }} {{ ! empty($bare) ? 'is-bare' : '' }} {{ $bodyClass ?? '' }}">
@if (\App\Support\Impersonation::active())
<div class="viewas" role="status">
  <span><strong>Vista de {{ $u->displayName() }}</strong> · Estás viendo su app tal como la ve. Es solo para mirar.</span>
  <form method="post" action="/volver-admin">@csrf<button type="submit">Volver al administrador</button></form>
</div>
@endif
<header class="pwa__top">
  <a class="brand" href="/{{ $pwa }}"><img class="brand__logo" src="{{ rd_asset('logo.svg') }}" alt="Rolling Dance" width="164" height="124"><span class="brand__tag">{{ $pwa === 'monitor' ? 'Monitor' : 'Escuela' }}</span></a>
  <div class="pwa__me">
    @if ($u->isAdmin())<a href="/admin" class="pwa__link">Admin</a>@endif
    @if ($pwa === 'app' && $u->isMonitor())<a href="/monitor" class="pwa__link">Monitor</a>@endif
    @if ($pwa === 'monitor')<a href="/app" class="pwa__link">Mi app</a>@endif
    <form method="post" action="/salir">@csrf<button class="pwa__link" type="submit">Salir</button></form>
  </div>
</header>
<main id="contenido" class="pwa__main">
  @if (\App\Support\TestMode::on())<div class="testbar" role="status">Modo test</div>@endif
  @include('partials.flash')
  @yield('content')
</main>
@include('partials.install', ['app' => $pwa === 'monitor' ? 'monitor' : 'app'])
@if (count($tabs) > 1 && empty($bare))
<nav class="tabbar" aria-label="Secciones">
  @foreach ($tabs as $href => [$label, $icon])
    <a href="{{ $href }}" {!! $active($href) ? 'aria-current="page"' : '' !!}>
      <i class="tabbar__ico"><svg viewBox="0 0 24 24" aria-hidden="true">{!! $icons[$icon] !!}</svg></i><span>{{ $label }}</span>
    </a>
  @endforeach
</nav>
@endif
<script src="{{ rd_asset('app.js') }}" defer></script>
<script src="{{ rd_asset('install.js') }}" defer></script>
@if (!empty($stripeJs))<script src="https://js.stripe.com/v3/" defer></script>@endif
@foreach (($scripts ?? []) as $s)<script src="{{ rd_asset($s) }}" defer></script>@endforeach
</body>
</html>
