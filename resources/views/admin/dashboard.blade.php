@extends('layouts.admin', ['scripts' => ['charts.js']])

@section('content')
<div class="adm__head">
  <h1 class="h1">Resumen</h1>
  <div class="actions">
    <a class="btn btn--sm" href="/admin/alumnos/nuevo">@icon('plus') Nueva alta</a>
    <a class="btn btn--sm btn--ghost" href="/admin/clases/nueva">@icon('plus') Nueva clase</a>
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
  <section class="card" aria-labelledby="tendencia">
    <div class="sf__cardhead"><h2 class="h3" id="tendencia">Altas y bajas por mes</h2><span class="muted small">Últimos 12 meses</span></div>
    @include('admin.partials.chart-joins')
  </section>
  <section class="card" aria-labelledby="ocupacion">
    <div class="sf__cardhead"><h2 class="h3" id="ocupacion">Ocupación de las clases</h2><a class="small" href="/admin/informes/asistencia">Ver asistencia</a></div>
    @if (! $occupancy)
      <p class="muted">Todavía no hay clases.</p>
    @else
      <ul class="meters">
        @foreach ($occupancy as $o)
          @php $state = $o['n'] > $o['cap'] ? 'over' : ($o['n'] === $o['cap'] && $o['cap'] ? 'full' : 'ok'); @endphp
          <li class="meters__row is-{{ $state }}">
            <a class="meters__name" href="/admin/clases/{{ $o['id'] }}"><strong>{{ $o['label'] }}</strong><small>{{ $o['detail'] }}</small></a>
            <span class="meters__bar" role="img" aria-label="{{ $o['n'] }} de {{ $o['cap'] }} plazas"><i style="width: {{ min(100, $o['pct']) }}%"></i></span>
            <span class="meters__fig"><small>{{ $state === 'over' ? ($o['n'] - $o['cap']).' de más' : ($state === 'full' ? 'Completa' : ($o['cap'] - $o['n']).' libres') }}{{ $o['waiting'] ? ' · '.$o['waiting'].' en espera' : '' }}</small> <strong>{{ $o['n'] }}/{{ $o['cap'] }}</strong></span>
          </li>
        @endforeach
      </ul>
    @endif
  </section>
</div>

<div class="adm__grid">
  <div>
    <section class="card" id="altas">
      <div class="sf__cardhead"><h2 class="h3">Altas en curso</h2>@php $nAltas = $trialsToAssign->count() + $trialsDone->count(); @endphp<span class="small muted">{{ $nAltas ? $nAltas.' '.($nAltas === 1 ? 'pendiente' : 'pendientes') : '' }}</span></div>
      @if ($trialsToAssign->isEmpty() && $trialsDone->isEmpty())
        <p class="muted">Nadie esperando: todas las altas tienen clase de prueba y clase fija.</p>
      @endif
      @if ($trialsToAssign->isNotEmpty())
        <h3 class="sf__sub sf__sub--first">Esperan su clase de prueba</h3>
        @foreach ($trialsToAssign as $s)
          <div class="sf__line">
            <div><a href="/admin/alumnos/{{ $s->id }}"><strong>{{ $s->fullName() }}</strong></a><small>{{ modality_label($s->modality) }}{{ $s->age() !== null ? ' · '.$s->age().' años' : '' }} · inscrito el {{ fmt_date($s->created_at) }}</small></div>
            <a class="btn btn--sm" href="/admin/alumnos/{{ $s->id }}?tab=clases#prueba">@icon('arrow-right') Asignar prueba</a>
          </div>
        @endforeach
      @endif
      @if ($trialsDone->isNotEmpty())
        <h3 class="sf__sub {{ $trialsToAssign->isEmpty() ? 'sf__sub--first' : '' }}">Prueba hecha · falta nivel y clase fija</h3>
        @foreach ($trialsDone as $s)
          <div class="sf__line">
            <div><a href="/admin/alumnos/{{ $s->id }}"><strong>{{ $s->fullName() }}</strong></a><small>Prueba el {{ $s->trialSession->label() }} · {{ modality_label($s->modality) }}</small></div>
            <a class="btn btn--sm btn--ghost" href="/admin/alumnos/{{ $s->id }}?tab=clases#grupos">@icon('arrow-right') Asignar clase</a>
          </div>
        @endforeach
      @endif
    </section>

    <section class="card sf__pay">
      <div class="sf__cardhead"><h2 class="h3">Últimos pagos</h2><a class="small" href="/admin/pagos">Ver todos</a></div>
      @if ($recentPayments->isEmpty())
        <p class="muted">Todavía no hay pagos.</p>
      @else
        <div class="tablewrap"><table class="table">
          <tbody>
          @foreach ($recentPayments as $p)
            <tr>
              <td>{{ fmt_date($p->paid_at ?? $p->created_at) }}<small>{{ \App\Models\Payment::KINDS[$p->kind] ?? '' }}</small></td>
              <td><a href="/admin/pagos/{{ $p->id }}">{{ $p->user->displayName() }}</a><small>{{ \Illuminate\Support\Str::limit($p->summary(), 40) }}</small></td>
              <td><span class="tag tag--{{ $p->status }}">{{ $p->statusLabel() }}</span></td>
              <td class="num"><strong>{{ money($p->amount_cents) }}</strong></td>
            </tr>
          @endforeach
          </tbody>
        </table></div>
      @endif
    </section>
  </div>

  <div>
    <section class="card">
      <div class="sf__cardhead"><h2 class="h3">Hoy · {{ DAY_NAMES[today()->dayOfWeekIso] }} {{ today()->day }}</h2><a class="small" href="/admin/calendario">Calendario</a></div>
      @if ($holiday)
        <p class="muted">Festivo: <strong>{{ $holiday->name }}</strong>. No hay clases.</p>
      @else
        @forelse ($today as $g)
          @php $sess = $todaySessions->get($g->id); @endphp
          <a class="gcard gcard--{{ $g->modality }} {{ $sess?->cancelled ? 'is-off' : '' }}" href="/admin/calendario?fecha={{ today()->toDateString() }}">
            <strong>{{ $g->time() }} · {{ $g->level?->name ?? 'Todos' }}</strong>
            <small>@if ($sess?->cancelled)Cancelada{{ $sess->cancel_reason ? ': '.$sess->cancel_reason : '' }}@else{{ $g->active_students_count }}/{{ $g->capacity }} alumnos · {{ modality_label($g->modality) }}{{ $g->monitor ? ' · '.$g->monitor->displayName() : '' }}@endif</small>
          </a>
        @empty
          <p class="muted">Hoy no hay clases.</p>
        @endforelse
      @endif
    </section>

    <section class="card">
      <div class="sf__cardhead"><h2 class="h3">Últimas altas</h2><a class="small" href="/admin/alumnos">Alumnos</a></div>
      @forelse ($recentStudents as $s)
        <div class="sf__line">
          <div><a href="/admin/alumnos/{{ $s->id }}"><strong>{{ $s->fullName() }}</strong></a><small>{{ fmt_date($s->created_at) }} · {{ modality_label($s->modality) }}</small></div>
          <span class="tag tag--{{ $s->status }}">{{ $s->statusLabel() }}</span>
        </div>
      @empty
        <p class="muted">Todavía no hay alumnos.</p>
      @endforelse
    </section>

    <section class="card">
      <h2 class="h3">Cobros automáticos</h2>
      <p class="small muted">Se hacen solos cada día a las 9:00: cobran las cuotas cuyo día ha llegado y reintentan las rechazadas cada {{ config('school.retry_after_days') }} días. El próximo cobro general es el {{ fmt_date($nextBilling) }}.</p>
      <form method="post" action="/admin/cobros/ejecutar" data-confirm-title="¿Cobrar ahora?" data-confirm="Se cobrarán con tarjeta las cuotas cuyo día ya ha llegado. A quien no tenga tarjeta o se la rechacen le llegará un email con el enlace de pago." data-confirm-ok="Cobrar ahora" data-confirm-tone="neutral">@csrf<button class="btn btn--sm btn--ghost" type="submit">@icon('euro') Ejecutar cobros ahora</button></form>
    </section>
  </div>
</div>
@endsection
