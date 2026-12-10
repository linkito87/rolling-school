@extends('layouts.pwa', ['pwa' => 'monitor'])

@php
  $u = auth()->user();
  $self = $subject->id === $u->id; // ¿ve sus propias clases o las de un monitor que ha elegido?
  $first = fn ($x) => explode(' ', trim($x->name ?: ''))[0] ?: $x->email;
  // En las píldoras, el nombre de pila; el nombre entero solo si dos monitores se llaman igual.
  $chip = fn ($m) => $monitors->filter(fn ($x) => $first($x) === $first($m))->count() > 1 ? $m->displayName() : $first($m);
  $q = fn ($d) => '/monitor?fecha='.$d->toDateString().$keep;
  $qs = $keep ? '?'.ltrim($keep, '&') : '';
  $dayName = fn ($d) => DAY_NAMES[$d->dayOfWeekIso].', '.$d->day.' de '.MONTHS[$d->month - 1];
  $n = $rows->count();
  $classes = fn (int $c) => $c === 1 ? '1 clase' : $c.' clases';
  $others = $next ? $rows->reject(fn ($r) => $r['group']->id === $next['group']->id) : $rows;
  // De quién es la clase, si no es obvio: al ver todas, o cuando hay sustitución.
  $who = function (array $r) use ($u, $all, $subject) {
      $g = $r['group'];
      if ($r['substitute']) {
          $whom = $g->monitor?->displayName() ?? 'su monitor';

          return $r['substitute']->id === $u->id ? 'Sustituyes a '.$whom : ($r['substitute']->id === $subject->id ? 'Sustituye a '.$whom : 'Sustituye '.$r['substitute']->displayName());
      }

      return $all ? ($g->monitor ? ($g->monitor_id === $u->id ? 'La das tú' : $g->monitor->displayName()) : 'Sin monitor') : null;
  };
@endphp

@section('content')
<div class="hello">
  @if ($date->isToday())
    <h1 class="h1">{{ $self || $all ? 'Hola, '.(explode(' ', $u->name ?: '')[0] ?: 'monitor') : 'Clases de '.$first($subject) }}</h1>
    <p>Hoy, {{ mb_strtolower($dayName($date)) }}{{ $n ? ': '.$classes($n) : '' }}</p>
  @else
    <h1 class="h1">{{ $dayName($date) }}</h1>
    <p>{{ $self || $all ? '' : $first($subject).': ' }}{{ $n ? $classes($n) : ($self || $all ? 'Sin clases' : 'sin clases') }} · <a class="link" href="/monitor{{ $qs }}">Volver a hoy</a></p>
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

<div class="kidtabs" role="group" aria-label="{{ $u->isAdmin() ? 'De quién se ven las clases' : 'Qué clases se ven' }}">
  @if ($u->isAdmin())
    {{-- El equipo elige: todas, o las de un monitor como las ve él (con sus sustituciones). --}}
    <a href="/monitor?fecha={{ $date->toDateString() }}" {!! $all ? 'aria-current="true"' : '' !!}>Todas</a>
    @foreach ($monitors as $m)
      <a href="/monitor?fecha={{ $date->toDateString() }}&monitor={{ $m->id }}" {!! ! $all && $subject->id === $m->id ? 'aria-current="true"' : '' !!}>{{ $m->id === $u->id ? 'Las mías' : $chip($m) }}</a>
    @endforeach
  @else
    <a href="/monitor?fecha={{ $date->toDateString() }}" {!! $all ? '' : 'aria-current="true"' !!}>Mis clases</a>
    <a href="/monitor?fecha={{ $date->toDateString() }}&todas=1" {!! $all ? 'aria-current="true"' : '' !!}>Todas</a>
  @endif
</div>

@if ($next)
  @php
    $g = $next['group'];
    $mins = (int) ceil(now()->diffInSeconds(today()->setTimeFromTimeString($g->starts_at), false) / 60);
    $when = $mins <= 0 ? 'En curso' : ($mins <= 90 ? 'Empieza en '.$mins.' min' : ($all ? 'La próxima clase de hoy' : ($self ? 'Tu próxima clase de hoy' : 'Su próxima clase de hoy')));
  @endphp
  <a class="tix" href="/monitor/clase/{{ $g->id }}/{{ $date->toDateString() }}{{ $qs }}">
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
      <a class="slot {{ $r['state'] === 'off' ? 'is-off' : '' }}" href="/monitor/clase/{{ $g->id }}/{{ $date->toDateString() }}{{ $qs }}">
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
    <p class="mb-0"><strong>{{ $all ? 'No hay clases este día.' : ($self ? 'No hay clases tuyas este día.' : $first($subject).' no tiene clases este día.') }}</strong></p>
    @if (! $all && $self && ! $u->isAdmin())<p class="muted mb-0">Si sustituyes a alguien y aún no te la han asignado, mira en <a class="link" href="/monitor?fecha={{ $date->toDateString() }}&todas=1">todas las clases</a>.</p>@endif
  </div>
@endif

@if ($all && ! $u->isAdmin())<p class="legal">Estás viendo las clases de toda la escuela. Puedes pasar lista en cualquiera si ese día la das tú.</p>@endif
@if (! $all && ! $self)<p class="legal">Ves las clases de {{ $subject->displayName() }} como las ve en su app, con sus sustituciones. Puedes pasar lista por {{ $first($subject) }}: cada marca queda a tu nombre.</p>@endif
@endsection
