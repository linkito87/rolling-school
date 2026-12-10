@extends('layouts.pwa', ['pwa' => 'monitor'])

@php
  $u = auth()->user();
  $keep = $u->isAdmin() ? (request('mias') ? '&mias=1' : '') : (request('todas') ? '&todas=1' : '');
  $q = fn ($d) => '/monitor?fecha='.$d->toDateString().$keep;
  $dayName = fn ($d) => DAY_NAMES[$d->dayOfWeekIso].', '.$d->day.' de '.MONTHS[$d->month - 1];
  $n = $rows->count();
  $classes = fn (int $c) => $c === 1 ? '1 clase' : $c.' clases';
  $others = $next ? $rows->reject(fn ($r) => $r['group']->id === $next['group']->id) : $rows;
  // De quién es la clase, si no es obvio: al ver todas, o cuando hay sustitución.
  $who = function (array $r) use ($u, $all) {
      $g = $r['group'];
      if ($r['substitute']) {
          return $r['substitute']->id === $u->id ? 'Sustituyes a '.($g->monitor?->displayName() ?? 'su monitor') : 'Sustituye '.$r['substitute']->displayName();
      }

      return $all ? ($g->monitor ? ($g->monitor_id === $u->id ? 'La das tú' : $g->monitor->displayName()) : 'Sin monitor') : null;
  };
@endphp

@section('content')
<div class="hello">
  @if ($date->isToday())
    <h1 class="h1">Hola, {{ explode(' ', $u->name ?: '')[0] ?: 'monitor' }}</h1>
    <p>Hoy, {{ mb_strtolower($dayName($date)) }}{{ $n ? ': '.$classes($n) : '' }}</p>
  @else
    <h1 class="h1">{{ $dayName($date) }}</h1>
    <p>{{ $n ? $classes($n) : 'Sin clases' }} · <a class="link" href="/monitor{{ $keep ? '?'.ltrim($keep, '&') : '' }}">Volver a hoy</a></p>
  @endif
</div>

<nav class="wk" aria-label="Elegir día">
  <div class="wk__head">
    <p class="wk__month">{{ fmt_month($week[0]['date']) }}{{ $week[0]['date']->month !== $week[6]['date']->month ? ' – '.fmt_month($week[6]['date']) : '' }}</p>
    <a href="{{ $q($date->copy()->subWeek()) }}" aria-label="Semana anterior">@icon('chevron-left')</a>
    <a href="{{ $q($date->copy()->addWeek()) }}" aria-label="Semana siguiente">@icon('chevron-right')</a>
  </div>
  <div class="wk__days">
    @foreach ($week as $d)
      <a href="{{ $q($d['date']) }}" class="{{ $d['date']->isToday() ? 'is-today' : '' }} {{ $d['count'] ? 'has-classes' : '' }}" {!! $d['date']->isSameDay($date) ? 'aria-current="date"' : '' !!}
         aria-label="{{ $dayName($d['date']) }}{{ $d['date']->isToday() ? ' (hoy)' : '' }}: {{ $d['count'] ? $classes($d['count']) : 'sin clases' }}">
        <b>{{ DAY_SHORT[$d['date']->dayOfWeekIso] }}</b><span>{{ $d['date']->day }}</span><i></i>
      </a>
    @endforeach
  </div>
</nav>

<div class="kidtabs" role="group" aria-label="Qué clases se ven">
  @if ($u->isAdmin())
    <a href="/monitor?fecha={{ $date->toDateString() }}" {!! $all ? 'aria-current="true"' : '' !!}>Todas las clases</a>
    <a href="/monitor?fecha={{ $date->toDateString() }}&mias=1" {!! $all ? '' : 'aria-current="true"' !!}>Solo las mías</a>
  @else
    <a href="/monitor?fecha={{ $date->toDateString() }}" {!! $all ? '' : 'aria-current="true"' !!}>Mis clases</a>
    <a href="/monitor?fecha={{ $date->toDateString() }}&todas=1" {!! $all ? 'aria-current="true"' : '' !!}>Todas</a>
  @endif
</div>

@if ($next)
  @php
    $g = $next['group'];
    $mins = (int) ceil(now()->diffInSeconds(today()->setTimeFromTimeString($g->starts_at), false) / 60);
    $when = $mins <= 0 ? 'En curso' : ($mins <= 90 ? 'Empieza en '.$mins.' min' : 'Tu próxima clase de hoy');
  @endphp
  <a class="tix" href="/monitor/clase/{{ $g->id }}/{{ $date->toDateString() }}">
    <div class="tix__date"><b>{{ $next['checked'] ? 'Han venido' : ($next['expected'] ? 'Esperas a' : 'Aún sin') }}</b><span>{{ $next['checked'] ?: $next['expected'] }}</span><i>{{ $next['checked'] ? 'de '.$next['expected'] : ($next['expected'] === 1 ? 'alumno' : 'alumnos') }}</i></div>
    <div>
      <p class="tix__k">{{ $when }}</p>
      <p class="tix__time">{{ $g->time() }}</p>
      <p class="tix__where">{{ modality_label($g->modality) }} · {{ $g->level?->name ?? 'Todos los niveles' }}@if ($g->location)<br>{{ $g->location }}@endif @if ($who($next))<br>{{ $who($next) }}@endif</p>
      <span class="tix__in">@icon('list-check'){{ $next['checked'] ? 'Seguir con la lista' : 'Pasar lista' }}</span>
    </div>
  </a>
@endif

@if ($others->isNotEmpty())
  @if ($next)<h2 class="sectitle">El resto del día</h2>@endif
  <div class="slots">
    @foreach ($others as $r)
      @php $g = $r['group']; @endphp
      <a class="slot {{ $r['state'] === 'off' ? 'is-off' : '' }}" href="/monitor/clase/{{ $g->id }}/{{ $date->toDateString() }}">
        <span class="slot__time"><strong>{{ substr($g->starts_at, 0, 5) }}</strong><small>{{ substr($g->ends_at, 0, 5) }}</small></span>
        <span class="slot__main">
          <strong>{{ $g->level?->name ?? 'Todos los niveles' }}</strong>
          <small>{{ modality_label($g->modality) }}{{ $g->location ? ' · '.$g->location : '' }}</small>
          @if ($who($r))<small>{{ $who($r) }}</small>@endif
        </span>
        @if ($r['state'] === 'off')
          <span class="tag tag--ko" title="{{ $r['session']->cancel_reason }}">{{ $r['session']->offLabel() }}</span>
        @elseif ($r['state'] === 'missing')
          <span class="tag tag--pending">Sin pasar lista</span>
        @elseif ($r['state'] === 'counting')
          <span class="slot__n"><b>{{ $r['checked'] }}</b><small>de {{ $r['expected'] }}</small></span>
        @else
          <span class="slot__n"><b>{{ $r['expected'] }}</b><small>{{ $r['expected'] === 1 ? 'alumno' : 'alumnos' }}</small></span>
        @endif
        <span class="slot__go" aria-hidden="true">›</span>
      </a>
    @endforeach
  </div>
@elseif (! $next)
  <div class="empty">
    <p class="mb-0"><strong>No hay clases {{ $all ? '' : 'tuyas ' }}este día.</strong></p>
    @if (! $all)<p class="muted mb-0">Si sustituyes a alguien y aún no te la han asignado, mira en <a class="link" href="/monitor?fecha={{ $date->toDateString() }}&todas=1">todas las clases</a>.</p>@endif
  </div>
@endif

@if ($all && ! $u->isAdmin())<p class="legal">Estás viendo las clases de toda la escuela. Puedes pasar lista en cualquiera si ese día la das tú.</p>@endif
@endsection
