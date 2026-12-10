@extends('layouts.pwa')

@section('content')
<div class="pagehead"><h1 class="h1">{{ $renew ? 'Condiciones actualizadas' : 'Un paso antes de empezar' }}</h1></div>
<form class="card" method="post" action="/app/condiciones">
  @csrf
  <p>{{ $renew ? 'La escuela ha actualizado sus condiciones. Léelas y acéptalas para seguir usando la app.' : 'Para usar la app, lee y acepta las condiciones de la escuela.' }}</p>
  @include('partials.terms', ['label' => 'He leído y acepto las condiciones de la escuela y la <a href="'.e(config('school.business.privacy_url')).'" target="_blank" rel="noopener">política de privacidad</a>.'])
  <button class="btn btn--lg btn--block" type="submit">Aceptar y continuar</button>
</form>
<form method="post" action="/salir" class="center mt-s">@csrf<button class="link" type="submit">Salir</button></form>
@endsection
