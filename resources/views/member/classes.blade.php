@extends('layouts.pwa')

@php $limit = config('school.cancel_limit_per_month'); @endphp

@section('content')
<div class="pagehead">
  <h1 class="h1">Clases</h1>
  <p>Las próximas clases. Si no puedes ir a una, avisa y la recuperas otro día.</p>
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

    @php $month = null; $first = array_slice($a['sessions'], 0, 8); $rest = array_slice($a['sessions'], 8); @endphp
    <div class="sessions">
      @forelse ($first as $x)
        @php $m = fmt_month($x['date']); @endphp
        @if ($m !== $month)
          @php $month = $m; @endphp
          <h3 class="month">{{ $m }}</h3>
        @endif
        @include('member._sess')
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
    @if ($rest)
      <details class="moreless">
        <summary>Ver {{ count($rest) }} {{ count($rest) === 1 ? 'clase más' : 'clases más' }}, hasta el {{ fmt_date($a['until']) }}</summary>
        <div class="sessions">
          @foreach ($rest as $x)
            @php $m = fmt_month($x['date']); @endphp
            @if ($m !== $month)
              @php $month = $m; @endphp
              <h3 class="month">{{ $m }}</h3>
            @endif
            @include('member._sess')
          @endforeach
        </div>
      </details>
    @endif
    @if ($s->status === 'active' && $a['sessions'])
      @php $sub = $s->subscription; @endphp
      @if ($sub?->ends_on)
        <p class="legal">Se ven las clases hasta el {{ fmt_date($a['until']) }}, el último día antes de la baja.</p>
      @elseif ($sub?->isPaused())
        <p class="legal">La cuota está en pausa hasta {{ fmt_month($sub->paused_until ?? $sub->next_charge_on) }}: mientras tanto no hay clases. Al reanudarla aparecen las siguientes.</p>
      @else
        <p class="legal">Se ven las clases hasta el {{ fmt_date($a['until']) }}: lo que está pagado y un mes más. Con cada cuota aparecen las siguientes.</p>
      @endif
    @endif
  </section>
@empty
  <div class="empty"><p>No tienes alumnos inscritos.</p></div>
@endforelse
<div class="howto">
  <strong>Cómo funciona</strong>
  <p>Puedes avisar hasta {{ config('school.cancel_notice_hours') }} horas antes de cada clase, un máximo de {{ $limit }} veces al mes. Cada clase avisada se puede recuperar en cualquier otra clase con plazas durante el mes siguiente.</p>
</div>
@endsection
