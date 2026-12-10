@extends('layouts.admin', ['scripts' => ['bulk.js']])

@php
  $d = $day->toDateString();
  $base = '/admin/sesiones/'.$group->id.'/';
  $dayName = DAY_NAMES[$day->dayOfWeekIso].' '.fmt_date($day);
  $expected = count(array_filter($rows, fn ($r) => ! $r['notified'] || $r['present']));
  $rolled = $came > 0;
  $over = $day->lt(today()) || ($day->isToday() && now()->format('H:i') >= substr($group->ends_at, 0, 5));
  $canMark = ! $future && ! $session->cancelled;
  $teacher = $session->substitute ?? $group->monitor;
@endphp

@section('content')
<a class="back" href="/admin/clases/{{ $group->id }}?tab=fechas">← {{ $group->label() }}</a>

<div class="adm__head">
  <div><p class="eyebrow">Asistencia de un día</p><h1 class="h1">{{ $dayName }}</h1></div>
  <div class="actions">
    <a class="btn btn--ghost" href="{{ $base.$day->copy()->subWeek()->toDateString() }}" aria-label="Semana anterior: {{ fmt_date($day->copy()->subWeek()) }}">‹ {{ fmt_day($day->copy()->subWeek()) }}</a>
    <a class="btn btn--ghost" href="{{ $base.$day->copy()->addWeek()->toDateString() }}" aria-label="Semana siguiente: {{ fmt_date($day->copy()->addWeek()) }}">{{ fmt_day($day->copy()->addWeek()) }} ›</a>
  </div>
</div>

<dl class="sf__facts">
  <div><dt>Clase</dt><dd>{{ $group->time() }} <small>{{ modality_label($group->modality) }} · {{ $group->level?->name ?? 'Todos los niveles' }}{{ $group->location ? ' · '.$group->location : '' }}</small></dd></div>
  <div><dt>Monitor</dt><dd>{{ $teacher?->displayName() ?? 'Sin asignar' }}@if ($session->substitute) <small>Sustituye a {{ $group->monitor?->displayName() ?? 'su monitor' }}</small>@endif</dd></div>
  <div><dt>Han venido</dt><dd>@if ($session->cancelled || $future)<span class="muted">—</span>@else{{ $came }} de {{ $expected }}@endif <small>{{ $notified ? ($notified === 1 ? '1 avisó que no venía' : $notified.' avisaron que no venían') : 'Nadie avisó de su ausencia' }}</small></dd></div>
  <div><dt>Lista</dt><dd>
    @if ($session->cancelled)<span class="tag tag--ko">{{ $session->offLabel() }}</span>
    @elseif ($future)<span class="tag">Aún no toca</span>
    @elseif ($rolled)<span class="tag tag--ok">Pasada</span>
    @elseif ($over)<span class="tag tag--pending">Sin pasar</span>
    @else<span class="tag">Aún no se ha pasado</span>@endif
    @if ($last)<small>Última marca: {{ $last->checker?->displayName() ?? 'alguien del equipo' }} · {{ fmt_date($last->checked_at, true) }}</small>@endif
  </dd></div>
</dl>

@if ($session->cancelled)
  <div class="alert alert--ko"><span class="alert__ico">!</span><div><strong>{{ $session->holiday_id ? 'Festivo: ese día no hay clase.' : 'La escuela canceló esta clase ese día.' }}</strong> {{ $session->cancel_reason ? ($session->holiday_id ? $session->cancel_reason.'.' : 'Motivo: '.$session->cancel_reason.'.') : '' }} No se puede marcar asistencia; sí quitar una marca que se pusiera por error.</div></div>
@elseif ($future)
  <div class="alert alert--info"><span class="alert__ico">i</span><div><strong>Este día aún no ha llegado.</strong> Esta es la lista de quien se espera. La asistencia se marca cuando se da la clase, en la app de monitores.</div></div>
@elseif (! $rolled && $over)
  <div class="alert alert--warn"><span class="alert__ico">!</span><div><strong>Nadie pasó lista este día.</strong> Si sabes quién vino, márcalo aquí; mientras tanto no cuenta en el informe de asistencia.</div></div>
@endif

<section class="card crud">
  <div class="crud__head">
    <div><h2 class="h3">Lista del día <span class="tag">{{ count($rows) }}</span></h2><p class="small muted">La lista se pasa en la app de monitores. Aquí se corrige: marca a quien vino o quita una marca puesta por error. No se avisa a la familia y cada cambio queda en el historial del alumno.</p></div>
    @if ($canMark)<button class="btn" type="button" data-dialog="dlg-add-att">@icon('plus') Añadir a alguien de otra clase</button>@endif
  </div>
  <div class="tablewrap"><table class="table table--day">
    <thead><tr><th>Alumno</th><th>Viene como</th><th>Asistencia</th><th>Marcado por</th><th></th></tr></thead>
    <tbody>
      @forelse ($rows as $r)
        @php $s = $r['student']; $c = $r['check']; $age = $s->age(); @endphp
        <tr>
          <td class="t-name"><a href="/admin/alumnos/{{ $s->id }}?tab=clases"><strong>{{ $s->fullName() }}</strong></a>@if ($age !== null)<small>{{ $age }} años</small>@endif</td>
          <td><span class="tag tag--{{ $c?->kind ?? $r['kind'] }}">{{ \App\Models\Attendance::KINDS[$c?->kind ?? $r['kind']] }}</span></td>
          <td>
            @if ($r['present'])<span class="tag tag--ok">Vino</span>@if ($r['notified'])<small>Había avisado de que no venía</small>@endif
            @elseif ($r['notified'])<span class="tag tag--pending">Avisó que no viene</span>
            @elseif ($session->cancelled || $future)<span class="muted">—</span>
            @elseif ($rolled)<span class="tag tag--ko">No vino</span>
            @else<span class="tag">Sin marcar</span>@endif
          </td>
          <td>@if ($c){{ $c->checker?->displayName() ?? 'Alguien del equipo' }}<small>{{ fmt_date($c->checked_at, true) }}</small>@else<span class="muted">—</span>@endif</td>
          <td class="t-right crud__act">
            @if ($r['present'])
              <form method="post" action="{{ $base.$d }}/asistencia" data-confirm-title="¿Quitar la asistencia de {{ $s->fullName() }}?"
                data-confirm="Constará como que no vino el {{ mb_strtolower($dayName) }}.{{ $c?->absence_id ? ' Vino a recuperar sin reserva: se le devuelve la clase por recuperar.' : ($c?->kind === 'recovery' ? ' Tenía la recuperación reservada para este día: sigue contando como usada.' : '') }} No se avisa a la familia y queda en su historial."
                data-confirm-ok="Quitar asistencia">@csrf<input type="hidden" name="student" value="{{ $s->id }}"><input type="hidden" name="present" value="0">
                <button class="btn btn--sm btn--ghost btn--danger" type="submit">@icon('x') Quitar asistencia</button></form>
            @elseif ($canMark)
              <form method="post" action="{{ $base.$d }}/asistencia">@csrf<input type="hidden" name="student" value="{{ $s->id }}"><input type="hidden" name="present" value="1">
                <button class="btn btn--sm btn--ghost" type="submit">@icon('check') Marcar que vino</button></form>
            @endif
          </td>
        </tr>
      @empty
        <tr><td colspan="5" class="muted">Esta clase no tiene alumnos fijos{{ $canMark ? '. Si vino alguien de otra clase, añádelo con el botón de arriba.' : '.' }}</td></tr>
      @endforelse
    </tbody>
  </table></div>
</section>

@if ($canMark)
<dialog class="sheet" id="dlg-add-att" aria-labelledby="add-att-title">
  <header class="sheet__head">
    <div><p class="sheet__eyebrow">{{ $dayName }} · {{ substr($group->starts_at, 0, 5) }}</p><h2 class="h3" id="add-att-title">Añadir a alguien de otra clase</h2></div>
    <button type="button" class="sheet__x" data-close aria-label="Cerrar">×</button>
  </header>
  <p class="small muted">Para quien vino este día sin ser de esta clase. Si tiene clases por recuperar, se le descuenta la más antigua; si no, queda como clase extra. No se avisa a la familia.</p>
  <form method="post" action="{{ $base.$d }}/asistencia">
    @csrf<input type="hidden" name="present" value="1">
    @if ($candidates->isEmpty())
      <p class="muted">No hay más alumnos en alta que añadir.</p>
    @else
      <input type="search" class="picklist__q" placeholder="Buscar por nombre…" data-filter="#pick-att" aria-label="Buscar alumno" autocomplete="off">
      <div class="picklist" id="pick-att">
        @foreach ($candidates as $c)
          <label><input type="radio" name="student" value="{{ $c->id }}" required>
            <span><strong>{{ $c->fullName() }}</strong><small>{{ $c->level?->name ?? 'Sin nivel' }} · {{ $c->groups->isEmpty() ? 'sin clase fija' : $c->groups->map(fn ($g) => DAY_SHORT[$g->weekday].' '.substr($g->starts_at, 0, 5))->join(' · ') }}{{ $c->credits ? ' · '.$c->credits.' por recuperar' : '' }}</small></span>
            @if ($c->status !== 'active')<span class="tag tag--{{ $c->status }} tag--xs">{{ $c->statusLabel() }}</span>@endif
          </label>
        @endforeach
      </div>
      <p class="muted small" data-filter-empty hidden>Ningún alumno con ese nombre.</p>
      <div class="sheet__foot"><button type="button" class="btn btn--ghost" data-close>Cancelar</button><button class="btn" type="submit">@icon('check') Marcar que vino</button></div>
    @endif
  </form>
</dialog>
@endif
@endsection
