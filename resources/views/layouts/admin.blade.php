@php
$path = '/'.trim(request()->path(), '/');
$user = auth()->user();
$alertCount = \App\Services\Alerts::count();
$nav = ['/admin' => 'Resumen', '/admin/alumnos' => 'Alumnos', '/admin/clases' => 'Clases', '/admin/calendario' => 'Calendario', '/admin/cuotas' => 'Cuotas', '/admin/pagos' => 'Pagos', '/admin/informes' => 'Informes', '/admin/avisos' => 'Avisos', '/admin/equipo' => 'Equipo', '/admin/ajustes' => 'Tarifas y condiciones', '/admin/papelera' => 'Papelera'];
if ($user->isSuperAdmin()) { $nav += ['/admin/configuracion' => 'Configuración', '/admin/actividad' => 'Actividad']; }
$navIcons = ['/admin' => 'home', '/admin/alumnos' => 'users', '/admin/clases' => 'clock', '/admin/calendario' => 'calendar', '/admin/cuotas' => 'repeat', '/admin/pagos' => 'euro', '/admin/informes' => 'chart', '/admin/avisos' => 'megaphone', '/admin/equipo' => 'badge', '/admin/ajustes' => 'tag', '/admin/papelera' => 'trash', '/admin/configuracion' => 'sliders', '/admin/actividad' => 'activity'];
$isActive = fn(string $href) => $href === '/admin' ? $path === '/admin' : (str_starts_with($path, $href) || ($href === '/admin/alumnos' && str_starts_with($path, '/admin/titulares')));
@endphp
<!doctype html>
<html lang="es">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="robots" content="noindex">
<title>{{ $title ?? 'Admin' }} · Admin Rolling School</title>
<meta name="theme-color" content="#0a0000">
<meta name="csrf" content="{{ csrf_token() }}">
<link rel="stylesheet" href="{{ rd_asset('app.css') }}">
<link rel="stylesheet" href="{{ rd_asset('school.css') }}">
<link rel="stylesheet" href="{{ rd_asset('admin.css') }}">
<link rel="icon" href="/assets/favicon.svg" type="image/svg+xml">
</head>
<body class="adm {{ $bodyClass ?? '' }}">
<aside class="adm__side">
  <a class="brand" href="/admin"><img class="brand__logo" src="{{ rd_asset('logo.svg') }}" alt="Rolling Dance" width="164" height="124"><span class="brand__tag">Escuela</span></a>
  @if (\App\Support\TestMode::on())<div class="testbar" role="status">Modo test</div>@endif
  <form class="adm__search" method="get" action="/admin/buscar" role="search" data-search>
    <input type="search" name="q" value="{{ $path === '/admin/buscar' ? request('q') : '' }}" placeholder="Buscar…" aria-label="Buscar alumnos, cuentas, pagos y clases" autocomplete="off" aria-expanded="false" aria-controls="sbox">
    <kbd aria-hidden="true">/</kbd>
    <div class="sbox" id="sbox" data-search-out hidden></div>
  </form>
  <nav class="adm__nav" aria-label="Administración">
    @foreach ($nav as $href => $label)
      @if ($href === '/admin/equipo')<div class="adm__navsep"></div>@endif
      <a href="{{ $href }}" {!! $isActive($href) ? 'aria-current="page"' : '' !!}>@icon($navIcons[$href] ?? 'check')<span>{{ $label }}</span>@if ($href === '/admin' && $alertCount)<b class="navbadge" title="Avisos pendientes">{{ $alertCount }}</b>@endif</a>
    @endforeach
  </nav>
  <div class="adm__me">
    <span>{{ $user->email }}</span>
    <a href="/cuenta/seguridad" {!! $path === '/cuenta/seguridad' ? 'aria-current="page"' : '' !!}>Mi cuenta</a>
    <a href="/">Ver web</a>
    <form method="post" action="/salir">@csrf<button class="link" style="color:#fff" type="submit">Salir</button></form>
  </div>
</aside>
<main class="adm__main">
  @include('partials.flash')
  @yield('content')
</main>
<script src="{{ rd_asset('app.js') }}" defer></script>
<script src="{{ rd_asset('search.js') }}" defer></script>
@foreach (($scripts ?? []) as $s)<script src="{{ rd_asset($s) }}" defer></script>@endforeach
</body>
</html>
