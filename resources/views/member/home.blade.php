@extends('layouts.pwa')

@php
  $several = $students->count() > 1;
  $anyActive = $students->contains(fn ($s) => $s->status === 'active');
  $kindLabel = fn (array $x) => $x['kind'] === 'trial' ? 'Clase de prueba' : ($x['kind'] === 'recovery' ? 'Recuperación' : 'Clase');
@endphp

@section('content')
<div class="hello">
  <h1 class="h1">Hola, {{ explode(' ', auth()->user()->name ?: '')[0] ?: 'patinador/a' }}</h1>
  <p>{{ DAY_NAMES[today()->dayOfWeekIso] }}, {{ today()->day }} de {{ MONTHS[today()->month - 1] }}</p>
</div>

@foreach ($open as $p)
  <div class="alert {{ $p->status === 'failed' ? 'alert--ko' : '' }}">
    <span class="alert__ico">€</span>
    <div>
      <h2 class="h3">{{ $p->status === 'failed' ? 'Cobro rechazado' : 'Pago pendiente' }}: {{ money($p->amount_cents) }}</h2>
      <p>{{ $p->summary() }}</p>
      @if ($p->failure_message)<p class="small muted">{{ $p->failure_message }}</p>@endif
      <a class="btn btn--dark btn--sm mt-s" href="{{ $p->payUrl() }}">@icon('euro')Pagar ahora</a>
    </div>
  </div>
@endforeach

@if ($cardMissing)
  <div class="alert">
    <span class="alert__ico">@icon('card')</span>
    <div>
      <h2 class="h3">Falta tu tarjeta</h2>
      <p>Las cuotas están puestas para cobrarse con tarjeta y no tienes ninguna guardada. Guardarla no cobra nada.</p>
      <a class="btn btn--dark btn--sm mt-s" href="/app/perfil#tarjeta">@icon('plus')Añadir tarjeta</a>
    </div>
  </div>
@endif

@if ($hero)
  @php
    $days = (int) today()->diffInDays($hero['date']);
    $who = $hero['student']->is_self && ! $several ? null : $hero['student']->first_name;
    $what = $hero['kind'] === 'trial' ? 'Clase de prueba' : ($hero['kind'] === 'recovery' ? 'Recuperación' : 'Próxima clase');
  @endphp
  <a class="tix" href="/app/clases">
    <div class="tix__date"><b>{{ DAY_SHORT[$hero['date']->dayOfWeekIso] }}</b><span>{{ $hero['date']->day }}</span><i>{{ mb_substr(MONTHS[$hero['date']->month - 1], 0, 3) }}</i></div>
    <div>
      <p class="tix__k">{{ $what }}{{ $who ? ' de '.$who : '' }}</p>
      <p class="tix__time">{{ $hero['group']->time() }}</p>
      <p class="tix__where">{{ modality_label($hero['group']->modality) }}@if ($hero['group']->location)<br>{{ $hero['group']->location }}@endif</p>
      <span class="tix__in">{{ $days === 0 ? 'Hoy' : ($days === 1 ? 'Mañana' : 'Dentro de '.$days.' días') }}</span>
    </div>
  </a>
@elseif ($anyActive)
  <div class="tix tix--none">
    <p class="tix__k">Sin clases en las próximas tres semanas</p>
    <p class="muted mb-0">Cuando haya una, la verás aquí.</p>
  </div>
@endif

@if ($anyActive)
  <nav class="quick" aria-label="Atajos">
    <a href="/app/clases">
      <span class="quick__ico">@icon('calendar-x')</span>
      <span>No puedo ir<small>Avisa y recupera la clase otro día</small></span>
    </a>
    <a href="{{ $credits->count() === 1 ? '/app/recuperar/'.$credits->first()->id : '/app/clases' }}" class="{{ $credits->isNotEmpty() ? 'is-hot' : '' }}">
      <span class="quick__ico">@icon('repeat')</span>
      <span>Recuperar<small>{{ $credits->isEmpty() ? 'No tienes clases por recuperar' : ($credits->count() === 1 ? 'Tienes 1 clase por recuperar' : 'Tienes '.$credits->count().' clases por recuperar') }}</small></span>
      @if ($credits->isNotEmpty())<b class="quick__n" aria-hidden="true">{{ $credits->count() }}</b>@endif
    </a>
  </nav>
@endif

@forelse ($students as $s)
  @php $sub = $s->subscription; @endphp
  <article class="child {{ wheel_class($loop->index) }}">
    <header class="child__head">
      <span class="wheel" aria-hidden="true">{{ initials($s->fullName()) }}</span>
      <div>
        <h2 class="child__name">{{ $s->first_name }}</h2>
        <p class="child__meta">{{ modality_label($s->modality) }}{{ $s->level ? ', '.mb_strtolower($s->level->name) : '' }}</p>
      </div>
      @if ($s->status !== 'active')<span class="tag tag--{{ $s->status }}">{{ $s->statusLabel() }}</span>@endif
    </header>
    <div class="child__body">
      @if ($s->status === 'pending_payment')
        <p>Falta completar el pago de la inscripción.</p>
      @elseif ($s->status === 'trial' && ! $s->trial_session_id)
        <div class="alert alert--info"><span class="alert__ico">i</span><div><strong>Estamos preparando {{ $s->is_self ? 'tu' : 'su' }} clase de prueba.</strong><br>Te avisaremos por email con el día y la hora.</div></div>
      @elseif ($s->status === 'trial')
        <div class="alert alert--info"><span class="alert__ico">i</span><div><strong>Después de la prueba</strong> {{ $s->is_self ? 'te' : 'le' }} asignaremos nivel y clase fija.</div></div>
      @elseif ($s->status === 'cancelled')
        <p class="muted">{{ $s->is_self ? 'Estás' : $s->first_name.' está' }} de baja. Si {{ $s->is_self ? 'quieres' : 'quiere' }} volver, escríbenos.</p>
      @endif

      @if ($next[$s->id])
        <ul class="dates">
          @foreach ($next[$s->id] as $n)
            <li class="{{ $n['session']?->cancelled ? 'is-off' : '' }}">
              @include('member._datebadge', ['date' => $n['date']])
              <div class="dates__main">
                <strong>{{ $n['group']->time() }}</strong>
                <small>{{ implode(', ', array_filter([$n['kind'] === 'regular' && $n['group']->location ? null : $kindLabel($n), $n['group']->location])) }}</small>
                @if ($n['session']?->cancelled && $n['session']->cancel_reason)<small>{{ $n['session']->holiday_id ? $n['session']->cancel_reason : 'Motivo: '.$n['session']->cancel_reason }}</small>@endif
              </div>
              @if ($n['session']?->cancelled)<span class="tag tag--ko">{{ $n['session']->holiday_id ? 'Festivo' : 'Sin clase' }}</span>@endif
            </li>
          @endforeach
        </ul>
      @elseif ($s->status === 'active' && ! ($hero && $hero['student']->is($s)))
        <p class="muted">Sin clases en las próximas tres semanas.</p>
      @endif
    </div>

    @if ($sub && $s->status !== 'cancelled')
      <footer class="child__foot">
        <div>
          <strong>{{ money($sub->amount_cents) }} <span class="child__plan">{{ mb_strtolower(period_label($sub->period)) }}</span></strong>
          <small>{{ $sub->weekly }} {{ $sub->weekly == 1 ? 'clase' : 'clases' }} a la semana</small>
          <small>
            @if ($sub->isPaused())
              Cuota en pausa hasta {{ fmt_month($sub->paused_until ?? $sub->next_charge_on) }}
            @elseif ($sub->ends_on)
              Baja el {{ fmt_date($sub->ends_on) }}
            @elseif ($sub->status !== 'active')
              {{ $sub->statusLabel() }}
            @elseif ($sub->next_charge_on)
              Próximo cobro el {{ fmt_date($sub->next_charge_on) }}
            @endif
          </small>
        </div>
        <a class="link" href="/app/pagos">Cuota y recibos</a>
      </footer>
      @if ($sub->isPaused())
        <p class="child__note">No se cobra nada y {{ $s->is_self ? 'conservas tu plaza' : $s->first_name.' conserva su plaza' }}. Si {{ $s->is_self ? 'vuelves' : 'vuelve' }} antes, escríbenos.</p>
      @elseif ($sub->discount_id && $sub->discount)
        <p class="child__note">Con el descuento {{ $sub->discount->label() }}{{ $sub->discount->isOnce() ? ', solo en el próximo cobro' : '' }}.</p>
      @endif
      @if ($sub->next_period && ! $sub->ends_on)
        <p class="child__note">Desde el {{ fmt_date($sub->next_charge_on) }}, pago {{ mb_strtolower(period_label($sub->next_period)) }}.</p>
      @endif
    @endif
  </article>
@empty
  <div class="empty">
    <h2 class="h3">Aún no hay nadie apuntado</h2>
    <p class="muted">Apúntate o apunta a tus hijos para empezar a patinar.</p>
    <a class="btn mt-s" href="/inscripcion">@icon('plus')Hacer una inscripción</a>
  </div>
@endforelse

@if ($students->isNotEmpty())
  <a class="addkid" href="/inscripcion">@icon('plus')Apuntar a otro alumno</a>
@endif

@endsection
