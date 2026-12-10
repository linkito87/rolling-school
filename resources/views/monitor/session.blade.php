@extends('layouts.pwa', ['pwa' => 'monitor', 'scripts' => ['monitor.js']])

@php
$kinds = \App\Models\Attendance::KINDS;
$main = array_filter($roster, fn ($r) => $r['kind'] === 'regular');
$others = array_filter($roster, fn ($r) => $r['kind'] !== 'regular');
@endphp

@section('content')
<a class="back" href="/monitor?fecha={{ $session->date->toDateString() }}">← Clases del día</a>
<div class="pagehead">
  <p class="eyebrow">{{ DAY_NAMES[$session->date->dayOfWeekIso] }} {{ fmt_date($session->date) }} · {{ $group->time() }}</p>
  <h1 class="h2">{{ modality_label($group->modality) }} · {{ $group->level?->name ?? 'Todos los niveles' }}</h1>
  @if ($session->substitute)<p class="small muted">{{ $session->substitute->id === auth()->id() ? 'Hoy sustituyes a '.($group->monitor?->displayName() ?? 'su monitor').'.' : 'Sustitución: da la clase '.$session->substitute->displayName().'.' }}</p>@endif
</div>

@if ($session->cancelled)
  <div class="alert alert--ko"><span class="alert__ico">!</span><div>{{ $session->holiday_id ? 'Festivo: no hay clase.' : 'Esta clase está cancelada por la escuela.' }}@if ($session->cancel_reason) <br><small>{{ $session->holiday_id ? $session->cancel_reason : 'Motivo: '.$session->cancel_reason }}</small>@endif</div></div>
@endif

<div class="offline" data-offline hidden></div>

<div class="rollhead">
  <span class="muted">Toca para marcar asistencia</span>
  <span class="rollcount" data-count>0</span>
</div>
<div class="rollbar" aria-hidden="true"><i data-rollbar></i></div>

<div data-roster="{{ $session->id }}">
  <div class="roll">
    @forelse ($main as $r)
      @include('monitor._row', ['r' => $r])
    @empty
      <p class="muted">Esta clase todavía no tiene alumnos fijos.</p>
    @endforelse
  </div>
  <h2 class="roll__sub" data-extra-head @if (! $others) hidden @endif>Recuperaciones, pruebas y extras</h2>
  <div class="roll" data-extra-list>
    @foreach ($others as $r)
      @include('monitor._row', ['r' => $r])
    @endforeach
  </div>
</div>

<div class="fab"><button type="button" class="btn btn--lg btn--dark" data-open-search>+ Añadir alumno</button></div>

<dialog class="search" data-search-panel>
  <div class="row row--between"><h2 class="h3 mb-0">Alumno de otra clase</h2><button type="button" class="link" data-close>Cerrar</button></div>
  <p class="small muted">Para recuperaciones o clases sueltas. Si tiene clases por recuperar, se descuenta una.</p>
  <input type="search" placeholder="Nombre o apellidos" data-search autocomplete="off">
  <div class="results" data-results></div>
</dialog>
<div style="height:5rem"></div>
@endsection
