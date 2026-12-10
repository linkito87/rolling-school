@extends('layouts.pwa', ['pwa' => 'monitor'])

@php $u = auth()->user(); $all = $u->isAdmin() ? ! request('mias') : (bool) request('todas'); $q = fn ($d) => '?fecha='.$d->toDateString().($u->isAdmin() ? (request('mias') ? '&mias=1' : '') : (request('todas') ? '&todas=1' : '')); @endphp

@section('content')
<div class="daynav">
  <a href="{{ $q($date->copy()->subDay()) }}" aria-label="Día anterior">‹</a>
  <div class="daynav__label">
    <strong>{{ $date->isToday() ? 'Hoy' : DAY_NAMES[$date->dayOfWeekIso] }}</strong>
    <span class="muted">{{ DAY_NAMES[$date->dayOfWeekIso] }} {{ fmt_date($date) }}</span>
  </div>
  <a href="{{ $q($date->copy()->addDay()) }}" aria-label="Día siguiente">›</a>
</div>

<div class="row row--between" style="margin-bottom:.8rem">
  @unless ($date->isToday())<a class="link" href="/monitor{{ $u->isAdmin() && request('mias') ? '?mias=1' : '' }}">Ir a hoy</a>@else<span></span>@endunless
  @if ($u->isAdmin())
    <a class="link" href="?fecha={{ $date->toDateString() }}{{ request('mias') ? '' : '&mias=1' }}">{{ request('mias') ? 'Ver todas las clases' : 'Solo mis clases' }}</a>
  @else
    <a class="link" href="?fecha={{ $date->toDateString() }}{{ request('todas') ? '' : '&todas=1' }}">{{ request('todas') ? 'Solo mis clases' : 'Ver todas (sustituciones)' }}</a>
  @endif
</div>

@forelse ($rows as $r)
  @php $g = $r['group']; @endphp
  <a class="classrow {{ $r['session']?->cancelled ? 'is-off' : '' }}" href="/monitor/clase/{{ $g->id }}/{{ $date->toDateString() }}">
    <span class="classrow__time"><strong>{{ substr($g->starts_at, 0, 5) }}</strong><small>{{ substr($g->ends_at, 0, 5) }}</small></span>
    <span class="classrow__main">
      <strong>{{ modality_label($g->modality) }}</strong>
      <small>{{ $g->level?->name ?? 'Todos los niveles' }}{{ $g->location ? ' · '.$g->location : '' }}{{ $all && ! $r['substitute'] && $g->monitor ? ' · '.$g->monitor->displayName() : '' }}@if ($r['substitute']) · {{ $r['substitute']->id === $u->id ? 'Sustituyes a '.($g->monitor?->displayName() ?? 'su monitor') : 'Sustituye '.$r['substitute']->displayName() }}@endif</small>
    </span>
    @if ($r['session']?->cancelled)
      <span class="tag tag--ko" title="{{ $r['session']->cancel_reason }}">{{ $r['session']->offLabel() }}</span>
    @else
      <span class="classrow__count">{{ $r['checked'] }}/{{ $r['expected'] }}</span>
    @endif
  </a>
@empty
  <div class="empty"><p>No hay clases {{ $all ? '' : 'tuyas ' }}este día.</p></div>
@endforelse
<p class="small center mt"><a href="/cuenta/seguridad">Mi cuenta</a><span class="instlink" data-inst-open hidden> · <a href="#instalar">Instalar la app</a></span></p>
@endsection
