@extends('layouts.pwa')

@section('content')
<div class="pagehead">
  <p class="eyebrow">Hola, {{ explode(' ', auth()->user()->name ?: '')[0] ?: 'patinador/a' }}</p>
  <h1 class="h1">{{ $students->count() > 1 ? 'Vuestras clases' : 'Tus clases' }}</h1>
</div>

@foreach ($open as $p)
  <div class="alert {{ $p->status === 'failed' ? 'alert--ko' : '' }}">
    <span class="alert__ico">€</span>
    <div>
      <h2 class="h3">{{ $p->status === 'failed' ? 'Cobro rechazado' : 'Pago pendiente' }} · {{ money($p->amount_cents) }}</h2>
      <p>{{ $p->summary() }}</p>
      @if ($p->failure_message)<p class="small muted">{{ $p->failure_message }}</p>@endif
      <a class="btn btn--sm" href="{{ $p->payUrl() }}">Pagar ahora</a>
    </div>
  </div>
@endforeach

@forelse ($students as $s)
  <article class="kidcard">
    <header class="kidcard__head">
      <span class="kidcard__avatar">{{ initials($s->fullName()) }}</span>
      <div>
        <div class="kidcard__name">{{ $s->first_name }}</div>
        <div class="kidcard__meta">{{ modality_label($s->modality) }}{{ $s->level ? ' · '.$s->level->name : '' }}</div>
      </div>
      <span class="tag">{{ $s->statusLabel() }}</span>
    </header>
    <div class="kidcard__body">
      @if ($s->status === 'pending_payment')
        <p>Falta completar el pago de la inscripción.</p>
      @elseif ($s->status === 'trial' && ! $s->trial_session_id)
        <div class="alert alert--info mb-0"><span class="alert__ico">i</span><div><strong>Estamos preparando tu clase de prueba.</strong><br>Te avisaremos por email con el día y la hora.</div></div>
      @elseif ($s->status === 'trial')
        <div class="alert alert--info mb-0"><span class="alert__ico">i</span><div><strong>Después de la prueba</strong> te asignaremos nivel y clase fija.</div></div>
      @elseif ($s->status === 'cancelled')
        <p class="muted">Este alumno está de baja. Si quieres volver, escríbenos.</p>
      @endif

      @foreach ($next[$s->id] as $n)
        <div class="next {{ $loop->first ? 'next--main' : '' }}">
          @include('member._datebadge', ['date' => $n['date']])
          <div class="next__main">
            <strong>{{ $n['kind'] === 'trial' ? 'Clase de prueba' : ($n['kind'] === 'recovery' ? 'Recuperación' : ($loop->first ? 'Próxima clase' : 'Clase')) }}</strong>
            <small>{{ DAY_NAMES[$n['date']->dayOfWeekIso] }} {{ fmt_day($n['date']) }} · {{ $n['group']->time() }}{{ $n['group']->location ? ' · '.$n['group']->location : '' }}</small>
            @if ($n['session']?->cancelled && $n['session']->cancel_reason)<small class="sess__why">{{ $n['session']->holiday_id ? $n['session']->cancel_reason : 'Motivo: '.$n['session']->cancel_reason }}</small>@endif
          </div>
          @if ($n['session']?->cancelled)<span class="tag tag--ko">{{ $n['session']->holiday_id ? 'Festivo' : 'Sin clase' }}</span>@endif
        </div>
      @endforeach

      @if ($s->subscription)
        <dl class="facts2">
          <div><dt>Tarifa</dt><dd>{{ $s->subscription->planLabel() }}</dd></div>
          <div><dt>Cuota</dt><dd>{{ money($s->subscription->amount_cents) }}@if ($s->subscription->discount_id && $s->subscription->discount) <small class="muted">{{ $s->subscription->discount->label() }}</small>@endif</dd></div>
          <div><dt>Suscripción</dt><dd><span class="tag tag--{{ $s->subscription->status }}">{{ $s->subscription->statusLabel() }}</span></dd></div>
          <div><dt>Próximo cobro</dt><dd>{{ $s->subscription->ends_on ? 'Baja el '.fmt_date($s->subscription->ends_on) : fmt_date($s->subscription->next_charge_on) }}</dd></div>
        </dl>
        @if ($s->subscription->isPaused())
          <p class="small muted">Cuota en pausa hasta {{ fmt_month($s->subscription->paused_until ?? $s->subscription->next_charge_on) }}: no se cobra nada y {{ $s->is_self ? 'conservas tu plaza' : $s->first_name.' conserva su plaza' }}. Si {{ $s->is_self ? 'vuelves' : 'vuelve' }} antes, escríbenos.</p>
        @endif
      @endif
      @if ($s->status === 'active')
        <a class="btn btn--ghost btn--sm" href="/app/clases">Ver clases y avisar ausencias</a>
      @endif
    </div>
  </article>
@empty
  <div class="empty">
    <h2 class="h3">Aún no tienes alumnos inscritos</h2>
    <p class="muted">Inscríbete o apunta a tus hijos para empezar.</p>
    <a class="btn mt-s" href="/inscripcion">Inscribirme</a>
  </div>
@endforelse

@if ($students->isNotEmpty())
  <p class="center"><a class="link" href="/inscripcion">+ Apuntar a otro alumno</a></p>
@endif

@endsection
