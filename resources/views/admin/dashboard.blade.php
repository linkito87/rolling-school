@extends('layouts.admin')

@section('content')
<div class="adm__head">
  <h1 class="h1">Resumen</h1>
  <div class="actions">
    <a class="btn btn--sm" href="/admin/alumnos/nuevo">+ Nueva alta</a>
    <a class="btn btn--sm btn--ghost" href="/admin/clases/nueva">+ Nueva clase</a>
  </div>
</div>

@if (count($alerts))
  <section class="alerts" aria-labelledby="avisos">
    <div class="alerts__head"><h2 class="h3" id="avisos">Pendiente de hacer</h2><span class="small muted">{{ count($alerts) }} {{ count($alerts) === 1 ? 'aviso' : 'avisos' }}</span></div>
    @foreach ($alerts as $a)
      <a class="alerts__row alerts__row--{{ $a['level'] }}" href="{{ $a['url'] }}">
        <span class="alerts__dot" aria-hidden="true"></span>
        <span><strong>{{ $a['title'] }}</strong>@if ($a['hint'])<small>{{ $a['hint'] }}</small>@endif</span>
        <span class="alerts__n">{{ in_array($a['key'], ['stripe', 'webhook', 'mail'], true) ? '' : $a['count'] }}</span>
        <span class="alerts__go">Ver</span>
      </a>
    @endforeach
  </section>
@else
  <div class="alert alert--done"><span class="alert__ico">✓</span><div><strong>Todo al día.</strong> No hay nada pendiente.</div></div>
@endif

<div class="kpis">
  <a class="kpi" href="/admin/alumnos?estado=active"><span>Alumnos activos</span><strong>{{ $kpi['active'] }}</strong></a>
  <a class="kpi" href="/admin/alumnos?estado=trial"><span>En prueba</span><strong>{{ $kpi['trial'] }}</strong></a>
  <a class="kpi" href="/admin/alumnos?estado=pending_payment"><span>Pendientes de pago</span><strong>{{ $kpi['pending'] }}</strong></a>
  <a class="kpi {{ $kpi['past_due'] ? 'kpi--ko' : '' }}" href="/admin/cuotas"><span>Impagados</span><strong>{{ $kpi['past_due'] }}</strong></a>
</div>

<section class="money" aria-labelledby="dinero">
  <div class="money__head">
    <h2 class="h3" id="dinero">Dinero</h2>
    <form method="get" class="money__month"><label class="filters__date">Mes <input type="month" name="mes" value="{{ $shown->format('Y-m') }}" max="{{ today()->format('Y-m') }}" data-autosubmit></label></form>
  </div>
  <div class="money__row">
    <div><span>Cobrado en {{ $shown->translatedFormat('F') }}</span><strong>{{ money($money['collected']) }}</strong></div>
    <div><span>Devuelto</span><strong class="{{ $money['refunded'] ? 'is-neg' : '' }}">{{ $money['refunded'] ? '−'.money($money['refunded']) : money(0) }}</strong></div>
    <div class="money__net"><span>Neto</span><strong>{{ money($money['net']) }}</strong></div>
    <div class="money__fc"><span>Previsto en {{ today()->addMonthNoOverflow()->translatedFormat('F') }}</span><strong>{{ money($forecast['amount']) }}</strong><small>{{ $forecast['count'] }} {{ $forecast['count'] === 1 ? 'cuota' : 'cuotas' }} el día {{ config('school.billing_day') }}</small></div>
  </div>
  <div class="money__season">
    <span class="money__label">Temporada {{ $season['label'] }} <small>hasta el {{ fmt_date($season['end']) }}, con las {{ $season['students'] }} altas actuales</small></span>
    <div class="money__bar" role="img" aria-label="Cobrado {{ money($season['collected']) }}, pendiente {{ money($season['open']) }}, por cobrar {{ money($season['projected']) }}">
      @php $t = max(1, $season['total']); @endphp
      <i class="is-paid" style="width:{{ round($season['collected'] / $t * 100, 1) }}%"></i><i class="is-open" style="width:{{ round($season['open'] / $t * 100, 1) }}%"></i><i class="is-next" style="width:{{ round($season['projected'] / $t * 100, 1) }}%"></i>
    </div>
    <dl class="money__legend">
      <div><dt><i class="is-paid"></i>Cobrado (neto)</dt><dd>{{ money($season['collected']) }}</dd></div>
      <div><dt><i class="is-open"></i>Pendiente de cobro</dt><dd>{{ money($season['open']) }}</dd></div>
      <div><dt><i class="is-next"></i>Cuotas por cobrar</dt><dd>{{ money($season['projected']) }}</dd></div>
      <div class="money__total"><dt>Previsión de la temporada</dt><dd>{{ money($season['total']) }}</dd></div>
    </dl>
  </div>
</section>

<div class="adm__grid">
  <div>
    <section class="card">
      <h2 class="h3">Clases de prueba por asignar <span class="tag">{{ $trialsToAssign->count() }}</span></h2>
      @forelse ($trialsToAssign as $s)
        <div class="row row--between" style="padding:.5rem 0;border-bottom:1px solid var(--line)">
          <div><a href="/admin/alumnos/{{ $s->id }}"><strong>{{ $s->fullName() }}</strong></a><br><small class="muted">{{ modality_label($s->modality) }} · {{ $s->age() !== null ? $s->age().' años' : '' }} · inscrito {{ fmt_date($s->created_at) }}</small></div>
          <a class="btn btn--sm" href="/admin/alumnos/{{ $s->id }}#prueba">Asignar prueba</a>
        </div>
      @empty
        <p class="muted">No hay alumnos esperando clase de prueba.</p>
      @endforelse
    </section>

    <section class="card">
      <h2 class="h3">Prueba hecha · falta nivel y grupo <span class="tag">{{ $trialsDone->count() }}</span></h2>
      @forelse ($trialsDone as $s)
        <div class="row row--between" style="padding:.5rem 0;border-bottom:1px solid var(--line)">
          <div><a href="/admin/alumnos/{{ $s->id }}"><strong>{{ $s->fullName() }}</strong></a><br><small class="muted">Prueba: {{ $s->trialSession->label() }} · {{ modality_label($s->modality) }}</small></div>
          <a class="btn btn--sm btn--ghost" href="/admin/alumnos/{{ $s->id }}#grupos">Asignar grupo</a>
        </div>
      @empty
        <p class="muted">Nada pendiente.</p>
      @endforelse
    </section>

    <section class="card">
      <h2 class="h3">Cobros fallidos</h2>
      @forelse ($failed as $p)
        <div class="row row--between" style="padding:.5rem 0;border-bottom:1px solid var(--line)">
          <div><a href="/admin/pagos/{{ $p->id }}"><strong>{{ money($p->amount_cents) }}</strong> · {{ $p->user->displayName() }}</a><br><small class="muted">{{ $p->failure_message }} · {{ $p->attempts }} intentos</small></div>
          <form method="post" action="/admin/pagos/{{ $p->id }}/cobrar">@csrf<button class="btn btn--sm btn--ghost" type="submit">Reintentar</button></form>
        </div>
      @empty
        <p class="muted">Sin cobros fallidos. 🎉</p>
      @endforelse
    </section>
  </div>

  <div>
    <section class="card">
      <h2 class="h3">Hoy · {{ DAY_NAMES[today()->dayOfWeekIso] }}</h2>
      @forelse ($today as $g)
        <a class="gcard gcard--{{ $g->modality }}" href="/admin/clases?vista=semana&amp;fecha={{ today()->toDateString() }}">
          <strong>{{ $g->time() }} · {{ $g->level?->name ?? 'Todos' }}</strong>
          <small>{{ modality_label($g->modality) }}{{ $g->monitor ? ' · '.$g->monitor->displayName() : '' }}</small>
        </a>
      @empty
        <p class="muted">Hoy no hay clases.</p>
      @endforelse
      <a class="btn btn--sm btn--ghost mt-s" href="/admin/clases">Ver calendario</a>
    </section>

    <section class="card">
      <h2 class="h3">Cobros automáticos</h2>
      <p class="small">Se ejecutan solos cada día a las 9:00 (tarea programada de Plesk). Cobran las cuotas cuyo día de cobro ya ha llegado y reintentan las fallidas cada {{ config('school.retry_after_days') }} días.</p>
      <form method="post" action="/admin/cobros/ejecutar" data-confirm="¿Ejecutar ahora los cobros pendientes?" data-confirm-ok="Cobrar ahora" data-confirm-tone="neutral">@csrf<button class="btn btn--sm btn--ghost" type="submit">Ejecutar ahora</button></form>
    </section>
  </div>
</div>
@endsection
