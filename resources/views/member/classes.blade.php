@extends('layouts.pwa')

@php $limit = config('school.cancel_limit_per_month'); @endphp

@section('content')
<div class="pagehead">
  <h1 class="h1">Clases</h1>
  <p>Las próximas cinco semanas. Si no puedes ir a una, avisa y la recuperas otro día.</p>
</div>

@include('member._kidtabs')

@forelse ($students as $s)
  @php $a = $agenda[$s->id]; @endphp
  <section data-kid-panel="{{ $s->id }}" class="mb-l {{ wheel_class($loop->index) }}">
    <div class="kidhead">
      <span class="wheel" aria-hidden="true">{{ initials($s->fullName()) }}</span>
      <div><h2 class="h2">{{ $s->first_name }}</h2><p>{{ modality_label($s->modality) }}{{ $s->level ? ', '.mb_strtolower($s->level->name) : '' }}</p></div>
    </div>

    @if ($s->status === 'active')
      <p class="meter">
        @for ($i = 0; $i < $limit; $i++)<i class="{{ $i < $a['used'] ? 'is-on' : '' }}"></i>@endfor
        <span>{{ $a['used'] === 0 ? 'Este mes no has avisado ninguna ausencia' : ($a['used'] >= $limit ? 'Has usado los '.$limit.' avisos de este mes' : 'Has usado '.$a['used'].' de '.$limit.' avisos este mes') }}</span>
      </p>
    @endif

    @if ($a['credits']->isNotEmpty())
      <h3 class="month">Por recuperar</h3>
      <div class="credits">
        @foreach ($a['credits'] as $c)
          <div class="credit">
            <div><strong>{{ $c->session->label() }}</strong><small>Recupérala antes del {{ fmt_date($c->recover_until) }}</small></div>
            <a class="btn btn--sm" href="/app/recuperar/{{ $c->id }}">@icon('repeat')Recuperar</a>
          </div>
        @endforeach
      </div>
    @endif

    @php $month = null; @endphp
    <div class="sessions">
      @forelse ($a['sessions'] as $x)
        @php $m = fmt_month($x['date']); @endphp
        @if ($m !== $month)
          @php $month = $m; @endphp
          <h3 class="month">{{ $m }}</h3>
        @endif
        @php
          $off = $x['kind'] === 'regular' && ($x['absence'] || $x['session']?->cancelled);
          $session = $x['session'] ?? $x['group']->sessionOn($x['date']);
          $changeable = $agendaSvc->isChangeable($session);
        @endphp
        <div class="sess {{ $off ? 'is-off' : '' }}">
          @include('member._datebadge', ['date' => $x['date']])
          <div class="next__main">
            <strong>{{ $x['group']->time() }}</strong>
            {{-- En sus clases fijas basta el sitio; en una recuperación o una prueba se dice además de qué clase se trata. --}}
            @if ($x['kind'] !== 'regular' || ! $x['group']->location)<small>{{ modality_label($x['group']->modality) }}, {{ mb_strtolower($x['group']->level?->name ?? 'Todos los niveles') }}</small>@endif
            @if ($x['group']->location)<small>{{ $x['group']->location }}</small>@endif
            @if ($x['session']?->cancelled && $x['session']->cancel_reason)<small class="sess__why">{{ $x['session']->holiday_id ? $x['session']->cancel_reason : 'Motivo: '.$x['session']->cancel_reason }}</small>@endif
          </div>
          <div class="sess__actions">
            @if ($x['session']?->cancelled)
              <span class="tag tag--ko">{{ $x['session']->holiday_id ? 'Festivo' : 'Sin clase' }}</span>
            @elseif ($x['kind'] === 'trial')
              <span class="tag tag--trial">Prueba</span>
            @elseif ($x['kind'] === 'recovery')
              <span class="tag tag--recovery">Recuperación</span>
              @if ($changeable)
                <form method="post" action="/app/recuperar/{{ $x['absence']->id }}/anular" data-confirm-title="¿Anular esta recuperación?" data-confirm="Podrás elegir otra clase para recuperar." data-confirm-ok="Anular recuperación">@csrf<button class="link small" type="submit">Anular</button></form>
              @endif
            @elseif ($x['absence'])
              <span class="tag">Avisado</span>
              @if ($changeable && ! $x['absence']->recovery_session_id)
                <form method="post" action="/app/ausencias/{{ $x['absence']->id }}/deshacer">@csrf<button class="link small" type="submit">Sí que iré</button></form>
              @endif
            @elseif ($changeable && $a['used'] < $limit)
              <form method="post" action="/app/clases/{{ $s->id }}/cancelar" data-confirm-title="{{ $s->is_self ? '¿No irás' : '¿'.$s->first_name.' no irá' }} el {{ mb_strtolower(DAY_NAMES[$x['date']->dayOfWeekIso]) }} {{ fmt_day($x['date']) }}?" data-confirm="{{ $s->is_self ? 'Podrás' : 'Podrá' }} recuperarla en otra clase con plazas durante un mes. No se envía ningún email." data-confirm-ok="Sí, avisar" data-confirm-tone="neutral">
                @csrf
                <input type="hidden" name="group" value="{{ $x['group']->id }}">
                <input type="hidden" name="date" value="{{ $x['date']->toDateString() }}">
                <button class="btn btn--ghost btn--sm" type="submit">No puedo ir</button>
              </form>
            @endif
          </div>
        </div>
      @empty
        <div class="empty">
          @if ($s->status === 'trial')
            <p>{{ $s->trial_session_id ? 'Tu clase de prueba ya ha pasado: pronto te asignaremos clase fija.' : 'Te avisaremos cuando tengamos tu clase de prueba.' }}</p>
          @else
            <p class="muted">No hay clases programadas.</p>
          @endif
        </div>
      @endforelse
    </div>
  </section>
@empty
  <div class="empty"><p>No tienes alumnos inscritos.</p></div>
@endforelse
<div class="howto">
  <strong>Cómo funciona</strong>
  <p>Puedes avisar hasta {{ config('school.cancel_notice_hours') }} horas antes de cada clase, un máximo de {{ $limit }} veces al mes. Cada clase avisada se puede recuperar en cualquier otra clase con plazas durante el mes siguiente.</p>
</div>
@endsection
