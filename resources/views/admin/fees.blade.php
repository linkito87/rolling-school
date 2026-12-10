@extends('layouts.admin')

@section('content')
<div class="adm__head">
  <h1 class="h1">Cuotas</h1>
  <div class="actions">
    <a class="btn btn--ghost" href="/admin/cuotas?export=xlsx">Excel de cuotas</a>
    <form method="post" action="/admin/cobros/ejecutar" data-confirm="¿Cobrar ahora todas las cuotas vencidas y reintentar las rechazadas?" data-confirm-ok="Cobrar ahora" data-confirm-tone="neutral">@csrf<button class="btn" type="submit">Cobrar vencidas ahora</button></form>
  </div>
</div>

<div class="kpis">
  <a class="kpi {{ $unprocessed->count() ? 'kpi--ko' : '' }}" href="#sin-procesar"><span>Sin procesar</span><strong>{{ $unprocessed->count() }}</strong><small>{{ money((int) $unprocessed->sum('amount_cents')) }}</small></a>
  <a class="kpi {{ $open->where('status', 'failed')->count() ? 'kpi--ko' : '' }}" href="#abiertos"><span>Rechazados</span><strong>{{ $open->where('status', 'failed')->count() }}</strong><small>{{ money((int) $open->where('status', 'failed')->sum('amount_cents')) }}</small></a>
  <a class="kpi" href="#abiertos"><span>Pendientes de pago</span><strong>{{ $open->where('status', 'pending')->count() }}</strong><small>{{ money((int) $open->where('status', 'pending')->sum('amount_cents')) }}</small></a>
  <a class="kpi" href="#proximo"><span>Cobro del {{ fmt_date($next) }}</span><strong>{{ $upcoming->count() }}</strong><small>{{ money((int) $upcoming->sum('amount_cents')) }}</small></a>
</div>

<section class="card" id="sin-procesar">
  <h2 class="h3">Cuotas vencidas sin procesar <span class="tag {{ $unprocessed->count() ? 'tag--ko' : '' }}">{{ $unprocessed->count() }}</span></h2>
  <p class="small muted">Su día de cobro ya ha pasado y todavía no se ha generado el cobro. Normalmente lo hace sola la tarea diaria de las 9:00; si aparecen aquí, pulsa «Cobrar vencidas ahora».</p>
  @if ($unprocessed->count())
  <div class="tablewrap"><table class="table">
    <thead><tr><th>Día de cobro</th><th>Alumno</th><th>Cuenta</th><th>Plan</th><th>Tarjeta</th><th class="num">Cuota</th></tr></thead>
    <tbody>
      @foreach ($unprocessed as $s)
        <tr>
          <td class="nowrap">{{ fmt_date($s->next_charge_on) }}</td>
          <td><a href="/admin/alumnos/{{ $s->student_id }}">{{ $s->student->fullName() }}</a></td>
          <td><a href="/admin/titulares/{{ $s->student->guardian_id }}">{{ $s->student->guardian->displayName() }}</a><small>{{ $s->student->guardian->email }}</small></td>
          <td>{{ $s->planLabel() }}</td>
          <td>{!! $s->student->guardian->hasCard() ? e($s->student->guardian->cardLabel()) : '<span class="tag tag--ko">Sin tarjeta</span>' !!}</td>
          <td class="num"><strong>{{ money($s->amount_cents) }}</strong></td>
        </tr>
      @endforeach
    </tbody>
  </table></div>
  @endif
</section>

<section class="card" id="abiertos">
  <h2 class="h3">Pagos abiertos <span class="tag">{{ $open->count() }}</span></h2>
  <p class="small muted">Rechazados por el banco y enlaces de pago sin pagar. Puedes reintentar el cobro con la tarjeta guardada, reenviar el enlace, marcarlo como cobrado si te han pagado en mano o dejarlo pendiente para que no se reintente con la tarjeta.</p>
  @forelse ($open as $p)
    <div class="feerow">
      <div class="feerow__main">
        <span class="tag tag--{{ $p->status }}">{{ $p->statusLabel() }}</span>
        <a href="/admin/pagos/{{ $p->id }}"><strong>{{ money($p->amount_cents) }}</strong> · {{ $p->user->displayName() }}</a>
        <small class="muted">{{ \App\Models\Payment::KINDS[$p->kind] ?? $p->kind }} · {{ \Illuminate\Support\Str::limit($p->summary(), 80) }} · {{ fmt_date($p->created_at) }}@if ($p->attempts) · {{ $p->attempts }} {{ $p->attempts === 1 ? 'intento' : 'intentos' }}@endif</small>
        @if ($p->status === 'failed' && $p->failure_message)<small class="feerow__why">{{ $p->failure_message }}</small>@endif
      </div>
      <div class="feerow__act">
        @if ($p->user->hasCard())
          <form method="post" action="/admin/pagos/{{ $p->id }}/cobrar" data-confirm="¿Cobrar {{ money($p->amount_cents) }} a la tarjeta {{ $p->user->cardLabel() }}?" data-confirm-ok="Cobrar" data-confirm-tone="neutral">@csrf<button class="btn btn--sm" type="submit">Cobrar</button></form>
        @endif
        <form method="post" action="/admin/pagos/{{ $p->id }}/reenviar">@csrf<button class="btn btn--sm btn--ghost" type="submit">Reenviar enlace</button></form>
        <form method="post" action="/admin/pagos/{{ $p->id }}/pagado" class="inline-form" data-confirm="¿Confirmas que has cobrado {{ money($p->amount_cents) }} en mano?" data-confirm-ok="Sí, cobrado" data-confirm-tone="neutral">@csrf
          <select name="method" aria-label="Cómo ha pagado" style="width:auto">@foreach (\App\Services\Billing::MANUAL_METHODS as $m)<option value="{{ $m }}">{{ ucfirst($m) }}</option>@endforeach</select>
          <button class="btn btn--sm btn--ghost" type="submit">Cobrado</button></form>
        @if ($p->status === 'failed')<form method="post" action="/admin/pagos/{{ $p->id }}/pendiente">@csrf<button class="btn btn--sm btn--ghost" type="submit" title="Deja de reintentar con la tarjeta">Dejar pendiente</button></form>@endif
      </div>
    </div>
  @empty
    <p class="muted">No hay pagos abiertos.</p>
  @endforelse
</section>

<section class="card" id="proximo">
  <h2 class="h3">Próximo cobro · {{ fmt_date($next) }} <span class="tag">{{ money((int) $upcoming->sum('amount_cents')) }}</span></h2>
  @php $nocard = $upcoming->filter(fn ($s) => ! $s->student->guardian->hasCard()); @endphp
  @if ($nocard->count())
    <div class="alert alert--warn"><span class="alert__ico">!</span><div><strong>{{ $nocard->count() }} sin tarjeta guardada.</strong> Su cobro fallará y les llegará un enlace de pago.</div></div>
  @endif
  @if ($upcoming->count())
  <div class="tablewrap"><table class="table">
    <thead><tr><th>Alumno</th><th>Cuenta</th><th>Plan</th><th>Tarjeta</th><th class="num">Cuota</th></tr></thead>
    <tbody>
      @foreach ($upcoming as $s)
        <tr>
          <td><a href="/admin/alumnos/{{ $s->student_id }}">{{ $s->student->fullName() }}</a></td>
          <td><a href="/admin/titulares/{{ $s->student->guardian_id }}">{{ $s->student->guardian->displayName() }}</a></td>
          <td>{{ $s->planLabel() }}</td>
          <td>{!! $s->student->guardian->hasCard() ? e($s->student->guardian->cardLabel()) : '<span class="tag tag--ko">Sin tarjeta</span>' !!}</td>
          <td class="num">{{ money($s->amount_cents) }}</td>
        </tr>
      @endforeach
    </tbody>
  </table></div>
  @else
    <p class="muted">No hay cuotas para ese día.</p>
  @endif
</section>
@endsection
