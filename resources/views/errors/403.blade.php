@extends('layouts.app', ['title' => 'Error 403'])

@section('content')
@php
$titles = [403 => 'Acceso restringido', 404 => 'No lo encontramos', 419 => 'La sesión ha caducado', 429 => 'Demasiados intentos', 500 => 'Algo ha fallado', 503 => 'Volvemos enseguida'];
$texts = [403 => 'No tienes permiso para ver esta página.', 404 => 'La página que buscas no existe o se ha movido.', 419 => 'Vuelve atrás, recarga la página e inténtalo de nuevo.', 429 => 'Espera unos minutos antes de volver a intentarlo.', 500 => 'Ha ocurrido un error inesperado. Inténtalo de nuevo en unos minutos.', 503 => 'Estamos actualizando la web. Vuelve en unos minutos.'];
$custom = isset($exception) ? $exception->getMessage() : '';
@endphp
<section class="wrap narrow center pad-xl">
  <p class="eyebrow">Error 403</p>
  <h1 class="h1">{{ $titles[403] }}</h1>
  <p class="lead">{{ 403 === 404 && $custom ? $custom : $texts[403] }}</p>
  <p><a class="btn" href="/">Ir al inicio</a></p>
</section>
@endsection
