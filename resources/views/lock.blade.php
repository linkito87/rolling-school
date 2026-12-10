<!doctype html>
<html lang="es">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title>Acceso privado · Rolling Dance</title>
<meta name="theme-color" content="#0a0000">
<link rel="stylesheet" href="{{ rd_asset('app.css') }}">
<link rel="icon" href="/assets/favicon.svg" type="image/svg+xml">
</head>
<body class="lock">
<main class="lock__main">
  <div class="brand"><img class="brand__logo brand__logo--xl" src="{{ rd_asset('logo-school.svg') }}" alt="Rolling School" width="164" height="110"></div>
  <div class="card lock__card">
    <h1 class="h2">Estamos preparando la pista</h1>
    <p class="muted">Esta web todavía no está abierta al público. Introduce la contraseña de acceso para verla: solo te la pedimos una vez, hasta que cierres el navegador.</p>
    @if (session('error'))
      <div class="flash flash--error" role="alert">{{ session('error') }}</div>
    @endif
    <form method="post" action="/acceso" class="stack">
      @csrf
      <input type="hidden" name="next" value="{{ $next ?? '/' }}">
      <label class="field">
        <span>Contraseña de acceso</span>
        <input type="password" name="password" required autofocus autocomplete="current-password">
      </label>
      <button class="btn btn--block" type="submit">Entrar</button>
    </form>
  </div>
</main>
</body>
</html>
