@extends('layouts.pwa', ['pwa' => 'monitor', 'scripts' => ['monitor.js']])

@php
$main = array_filter($roster, fn ($r) => $r['kind'] === 'regular');
$others = array_filter($roster, fn ($r) => $r['kind'] !== 'regular');
$day = $session->date;
@endphp

@section('content')
<a class="back" href="/monitor?fecha={{ $day->toDateString() }}{{ $keep }}">← {{ $day->isToday() ? 'Clases de hoy' : 'Clases del '.mb_strtolower(DAY_NAMES[$day->dayOfWeekIso]).' '.$day->day }}</a>
<div class="pagehead">
  <p class="eyebrow">{{ DAY_NAMES[$day->dayOfWeekIso] }} {{ fmt_date($day) }} · {{ $group->time() }}</p>
  <h1 class="h1">{{ modality_label($group->modality) }} · {{ $group->level?->name ?? 'Todos los niveles' }}</h1>
  @if ($group->location)<p>{{ $group->location }}</p>@endif
  @if ($session->substitute)<p>{{ $session->substitute->id === auth()->id() ? 'Hoy sustituyes a '.($group->monitor?->displayName() ?? 'su monitor').'.' : 'Sustitución: da la clase '.$session->substitute->displayName().'.' }}</p>@endif
</div>

@if ($session->cancelled)
  <div class="alert alert--ko"><span class="alert__ico">@icon('calendar-x')</span><div><h2 class="h3">{{ $session->holiday_id ? 'Festivo: no hay clase' : 'Clase cancelada por la escuela' }}</h2>@if ($session->cancel_reason)<p>{{ $session->holiday_id ? $session->cancel_reason : 'Motivo: '.$session->cancel_reason }}</p>@endif</div></div>
@endif

<div class="netnote" data-offline role="status" hidden></div>
<div class="flash flash--error" data-rollerr role="alert" hidden></div>

<div class="tally" data-tally>
  <div class="tally__row"><span class="tally__k">Han venido</span><span class="tally__n"><b data-count>0</b> de <span data-total>{{ count($roster) }}</span></span></div>
  <div class="tally__bar" aria-hidden="true"><i data-rollbar></i></div>
</div>
<p class="legal tally__hint">@if ($day->lt(today()))Este día ya pasó: puedes corregir la lista. Toca a quien vino, o vuelve a tocar para quitar una marca puesta por error. Cada cambio queda en el historial del alumno.@else Toca a cada alumno que haya venido; si te equivocas, vuelve a tocarlo para quitar la marca. Se guarda solo, también sin cobertura.@endif</p>

<div data-roster data-group="{{ $group->id }}" data-date="{{ $day->toDateString() }}">
  <div class="roster">
    @forelse ($main as $r)
      @include('monitor._row', ['r' => $r])
    @empty
      <div class="empty"><p class="mb-0"><strong>Esta clase todavía no tiene alumnos fijos.</strong></p><p class="muted mb-0">Si viene alguien de otra clase, añádelo con el botón de abajo.</p></div>
    @endforelse
  </div>
  <h2 class="roster__sub" data-extra-head @if (! $others) hidden @endif>Recuperaciones, pruebas y extras</h2>
  <div class="roster" data-extra-list>
    @foreach ($others as $r)
      @include('monitor._row', ['r' => $r])
    @endforeach
  </div>
</div>

<div class="dock"><button type="button" class="btn btn--dark" data-open-search>@icon('plus')Añadir un alumno de otra clase</button></div>

<dialog class="finder" data-search-panel aria-labelledby="finder-t">
  <div class="finder__head">
    <div><h2 class="h3" id="finder-t">Añadir un alumno de otra clase</h2><p class="muted small">Para recuperaciones o clases sueltas. Si tiene clases por recuperar, se le descuenta una.</p></div>
    <button type="button" class="finder__x" data-close aria-label="Cerrar">@icon('x')</button>
  </div>
  <label class="field"><span>Nombre o apellidos</span><input type="search" data-search autocomplete="off" enterkeyhint="search"></label>
  <div class="finder__list" data-results aria-live="polite"><p class="muted small">Escribe al menos dos letras.</p></div>
</dialog>
@endsection
