@extends('layouts.pwa')

@php $limit = config('school.cancel_limit_per_month'); @endphp

@section('content')
<div class="pagehead">
  <p class="eyebrow">Próximas 5 semanas</p>
  <h1 class="h1">Mis clases</h1>
</div>

@include('member._kidtabs')

@forelse ($students as $s)
  @php $a = $agenda[$s->id]; @endphp
  <section data-kid-panel="{{ $s->id }}" class="mb-l">
    @if ($students->count() > 1)<h2 class="h2">{{ $s->first_name }}</h2>@endif

    @if ($s->status === 'active')
      <div class="row row--between mt-s">
        <span class="meter" title="Avisos este mes">
          @for ($i = 0; $i < $limit; $i++)<i class="{{ $i < $a['used'] ? 'is-on' : '' }}"></i>@endfor
          {{ $a['used'] }}/{{ $limit }} avisos este mes
        </span>
      </div>
    @endif

    @if ($a['credits']->isNotEmpty())
      <h3 class="month">Clases por recuperar</h3>
      <div class="credits">
        @foreach ($a['credits'] as $c)
          <div class="credit">
            <div><strong>{{ $c->session->label() }}</strong><small>Recupérala antes del {{ fmt_date($c->recover_until) }}</small></div>
            <a class="btn btn--sm" href="/app/recuperar/{{ $c->id }}">Recuperar</a>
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
            <small>{{ modality_label($x['group']->modality) }} · {{ $x['group']->level?->name ?? 'Todos los niveles' }}{{ $x['group']->location ? ' · '.$x['group']->location : '' }}</small>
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
              <form method="post" action="/app/clases/{{ $s->id }}/cancelar" data-confirm-title="¿{{ $s->first_name }} no irá el {{ fmt_day($x['date']) }}?" data-confirm="Podrás recuperarla en otra clase durante un mes." data-confirm-ok="Avisar de que no va" data-confirm-tone="neutral">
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
            <p>{{ $s->trial_session_id ? 'Tu clase de prueba ya ha pasado: pronto te asignaremos grupo.' : 'Te avisaremos cuando tengamos tu clase de prueba.' }}</p>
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
<p class="legal center mt">Puedes avisar hasta {{ config('school.cancel_notice_hours') }} h antes de cada clase, un máximo de {{ $limit }} veces al mes. Cada clase avisada se puede recuperar en cualquier otra clase con plazas durante el mes siguiente.</p>
@endsection
