<!doctype html>
<html lang="es">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<meta http-equiv="refresh" content="0;url={{ $url }}">
<title>{{ $title }} · Rolling School</title>
<meta name="theme-color" content="#0a0000">
<link rel="stylesheet" href="{{ rd_asset('app.css') }}">
<link rel="icon" href="/assets/favicon.svg" type="image/svg+xml">
</head>
<body class="lock">
<main class="lock__main">
  <div class="brand"><img class="brand__logo brand__logo--xl" src="{{ rd_asset('logo-school.svg') }}" alt="Rolling School" width="164" height="110"></div>
  <div class="card lock__card">
    <h1 class="h2">{{ $title }}</h1>
    <p class="muted">Un momento. Si no cambia sola, <a href="{{ $url }}">pulsa aquí para continuar</a>.</p>
  </div>
</main>
</body>
</html>
