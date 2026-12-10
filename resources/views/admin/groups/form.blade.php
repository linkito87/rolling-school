@extends('layouts.admin', ['scripts' => ['tabs.js', 'bulk.js']])

@php
$tabs = ['alumnos' => 'Alumnos', 'fechas' => 'Próximas fechas', 'datos' => 'Datos de la clase'];
$tab = array_key_exists((string) request('tab'), $tabs) ? request('tab') : 'alumnos';
$enrolled = $students->where('status', 'active')->count();
@endphp

@section('content')
<a class="back" href="/admin/clases">← Clases y calendario</a>

@unless ($group->exists)
  <div class="adm__head"><h1 class="h1">Nueva clase</h1></div>
  <div class="sf__form">@include('admin.groups._fields')</div>
@else
<div class="adm__head">
  <div><p class="eyebrow">Clase</p><h1 class="h1">{{ $group->label() }}</h1></div>
  <div class="actions">
    @unless ($group->active)<span class="tag tag--ko">Desactivada</span>@endunless
    <a class="btn btn--ghost" href="/admin/alumnos?grupo={{ $group->id }}">Ver en Alumnos</a>
  </div>
</div>

<dl class="sf__facts">
  <div><dt>Horario</dt><dd>{{ DAY_NAMES[$group->weekday] }} <small>{{ $group->time() }}{{ $group->location ? ' · '.$group->location : '' }}</small></dd></div>
  <div><dt>Monitor</dt><dd>{{ $group->monitor?->displayName() ?? 'Sin asignar' }}</dd></div>
  <div><dt>Plazas</dt><dd><span class="{{ $enrolled > $group->capacity ? 'sf__due' : '' }}">{{ $enrolled }} de {{ $group->capacity }}</span> <small>{{ $enrolled >= $group->capacity ? 'Completa' : ($group->capacity - $enrolled).' libres' }}</small></dd></div>
  <div><dt>Nivel</dt><dd>{{ $group->level?->name ?? 'Todos los niveles' }} <small>{{ modality_label($group->modality) }}</small></dd></div>
</dl>

<div class="sf" data-tabs>
  <nav class="sf__tabs" role="tablist" aria-label="Clase">
    @foreach ($tabs as $k => $label)
      <a href="?tab={{ $k }}" role="tab" data-tab="{{ $k }}" aria-selected="{{ $tab === $k ? 'true' : 'false' }}">{{ $label }}@if ($k === 'alumnos')<b class="sf__count sf__count--soft">{{ $students->count() }}</b>@endif</a>
    @endforeach
  </nav>

  {{-- ================= Alumnos ================= --}}
  <section class="sf__panel" data-panel="alumnos" role="tabpanel" @if ($tab !== 'alumnos') hidden @endif>
    <section class="card crud">
      <div class="crud__head">
        <div><h2 class="h3">Alumnos fijos <span class="tag">{{ $students->count() }}</span></h2><p class="small muted">Vienen cada semana a esta clase. Los que recuperan o hacen la prueba un día suelto no salen aquí: los ve el monitor al pasar lista.</p></div>
        <button type="button" class="btn btn--sm" data-dialog="dlg-add-students" @disabled(! $group->active)>+ Añadir alumnos</button>
      </div>
      <div class="tablewrap"><table class="table">
        <thead><tr><th>Alumno</th><th>Cuenta</th><th>Nivel</th><th>Estado</th><th>Desde</th><th></th></tr></thead>
        <tbody>
          @forelse ($students as $s)
            <tr>
              <td class="t-name"><a href="/admin/alumnos/{{ $s->id }}"><strong>{{ $s->fullName() }}</strong></a><small>{{ $s->age() !== null ? $s->age().' años' : 'Sin fecha de nacimiento' }}</small></td>
              <td class="t-mail">{{ $s->guardian->email }}<small>{{ $s->guardian->phone }}</small></td>
              <td>{{ $s->level?->name ?? 'Sin nivel' }}</td>
              <td><span class="tag tag--{{ $s->status }}">{{ $s->statusLabel() }}</span></td>
              <td class="t-nowrap">{{ $s->pivot->since ? fmt_date(\Illuminate\Support\Carbon::parse($s->pivot->since)) : '—' }}</td>
              <td class="t-right crud__act">
                <form method="post" action="/admin/clases/{{ $group->id }}/alumnos/{{ $s->id }}/quitar" data-confirm-title="¿Quitar a {{ $s->fullName() }} de esta clase?" data-confirm="Se queda sin esta clase fija. Sigue de alta y con su cuota. No se le envía ningún email." data-confirm-ok="Quitar de la clase">@csrf<button class="btn btn--sm btn--ghost btn--danger" type="submit">Quitar</button></form>
              </td>
            </tr>
          @empty
            <tr><td colspan="6" class="muted">Todavía no hay alumnos en esta clase.</td></tr>
          @endforelse
        </tbody>
      </table></div>
    </section>
  </section>

  {{-- ================= Próximas fechas ================= --}}
  <section class="sf__panel" data-panel="fechas" role="tabpanel" @if ($tab !== 'fechas') hidden @endif>
    <section class="card crud">
      <div class="crud__head">
        <div><h2 class="h3">Próximas fechas</h2><p class="small muted">Para cancelar un día, escribe el motivo: se envía por email a los apuntados y se les da una recuperación. Los festivos se ponen en <a href="/admin/clases?vista=mes">Clases y calendario</a>.</p></div>
      </div>
      <div class="tablewrap"><table class="table">
        <thead><tr><th>Fecha</th><th>Estado</th><th></th></tr></thead>
        <tbody>
        @foreach ($upcoming as $u)
          @php $s = $u['session']; $d = $u['date']->toDateString(); @endphp
          <tr>
            <td class="t-name"><strong>{{ DAY_NAMES[$u['date']->dayOfWeekIso] }} {{ fmt_date($u['date']) }}</strong><small>{{ $group->time() }}</small></td>
            <td>
              @if ($s?->cancelled)<span class="tag tag--ko">{{ $s->offLabel() }}</span>@if ($s->cancel_reason)<small>{{ $s->holiday_id ? $s->cancel_reason : 'Motivo: '.$s->cancel_reason }}</small>@endif
              @elseif (! $group->active)<span class="tag tag--ko">Clase desactivada</span>
              @else<span class="tag tag--ok">Hay clase</span>@endif
            </td>
            <td class="t-right crud__act">
              <a class="btn btn--sm btn--ghost" href="/monitor/clase/{{ $group->id }}/{{ $d }}">Ver lista</a>
              @if ($s?->cancelled)
                @unless ($s->holiday_id)<form method="post" action="/admin/sesiones/{{ $group->id }}/{{ $d }}/reactivar">@csrf<button class="btn btn--sm btn--ghost" type="submit">Reactivar</button></form>@endunless
              @elseif ($group->active)
                <button type="button" class="btn btn--sm btn--ghost btn--danger" data-dialog="dlg-cancel-{{ $d }}">Cancelar…</button>
              @endif
            </td>
          </tr>
        @endforeach
        </tbody>
      </table></div>
    </section>
  </section>

  {{-- ================= Datos ================= --}}
  <section class="sf__panel" data-panel="datos" role="tabpanel" @if ($tab !== 'datos') hidden @endif>
    <div class="sf__cols">
      @include('admin.groups._fields')
      <div>
        <section class="card">
          <h2 class="h3">Estado de la clase</h2>
          @if ($group->active)
            <p class="small muted">Desactívala si deja de darse durante un tiempo (obras, falta de monitor…). Avisamos a sus alumnos con el motivo y se anulan las reservas futuras.</p>
            <form method="post" action="/admin/clases/{{ $group->id }}/disponibilidad" data-confirm-title="¿Desactivar esta clase?" data-confirm="Avisaremos por email a sus alumnos con el motivo y se anularán las reservas futuras." data-confirm-ok="Desactivar y avisar">
              @csrf
              <label class="field"><span>Motivo <small>lo leerán los alumnos</small></span><input type="text" name="reason" maxlength="250" minlength="4" required placeholder="Obras en la pista hasta enero"></label>
              <button class="btn btn--sm btn--danger" type="submit">Desactivar y avisar por email</button>
            </form>
          @else
            <p><span class="tag tag--ko">Desactivada</span> {{ $group->inactive_reason }}</p>
            <form method="post" action="/admin/clases/{{ $group->id }}/disponibilidad">@csrf<button class="btn btn--sm" type="submit">Activar de nuevo</button></form>
          @endif
        </section>
        <section class="card adm__danger">
          <h2 class="h3">Eliminar</h2>
          <p class="small muted">Desaparece de los horarios; el historial de asistencia se conserva y se puede recuperar desde la Papelera. Antes hay que quitar a sus alumnos.</p>
          <form method="post" action="/admin/clases/{{ $group->id }}/eliminar" data-confirm-title="¿Eliminar esta clase?" data-confirm="Desaparecerá de los horarios. El historial de asistencia se conserva." data-confirm-ok="Eliminar clase">@csrf<button class="link link--danger" type="submit">Eliminar clase</button></form>
        </section>
      </div>
    </div>
  </section>
</div>

{{-- Añadir alumnos --}}
<dialog class="sheet" id="dlg-add-students" aria-labelledby="add-students-title">
  <header class="sheet__head">
    <div><p class="sheet__eyebrow">{{ $group->label() }}</p><h2 class="h3" id="add-students-title">Añadir alumnos</h2></div>
    <button type="button" class="sheet__x" data-close aria-label="Cerrar">×</button>
  </header>
  <form method="post" action="/admin/clases/{{ $group->id }}/alumnos">
    @csrf
    @if ($candidates->isEmpty())
      <p class="muted">No hay más alumnos de {{ mb_strtolower(modality_label($group->modality)) }} que añadir.</p>
    @else
      <input type="search" class="picklist__q" placeholder="Buscar por nombre…" data-filter="#pick-students" aria-label="Buscar alumno" autocomplete="off">
      <div class="picklist" id="pick-students">
        @foreach ($candidates as $c)
          <label><input type="checkbox" name="ids[]" value="{{ $c->id }}">
            <span><strong>{{ $c->fullName() }}</strong><small>{{ $c->level?->name ?? 'Sin nivel' }} · {{ $c->groups->isEmpty() ? 'sin clase fija' : $c->groups->map(fn ($g) => DAY_SHORT[$g->weekday].' '.substr($g->starts_at, 0, 5))->join(' · ') }} · {{ $c->subscription?->weekly ?? 1 }}/sem</small></span>
            @if ($c->status !== 'active')<span class="tag tag--{{ $c->status }} tag--xs">{{ $c->statusLabel() }}</span>@endif
          </label>
        @endforeach
      </div>
      <p class="muted small" data-filter-empty hidden>Ningún alumno con ese nombre.</p>
      <p class="small muted mt-s"><strong data-pick-count="#pick-students">0</strong> marcados · quedan {{ max(0, $group->capacity - $enrolled) }} plazas. Con tarifa de 1 clase a la semana, esta clase sustituye a la que tengan.</p>
      <div class="sheet__actions mt-s">
        <button class="btn btn--ghost" type="submit" name="notify" value="0">Añadir</button>
        <button class="btn" type="submit" name="notify" value="1">Añadir y avisar por email</button>
      </div>
    @endif
  </form>
</dialog>

{{-- Cancelar un día --}}
@foreach ($upcoming as $u)
  @php $s = $u['session']; $d = $u['date']->toDateString(); @endphp
  @if (! $s?->cancelled && $group->active)
  <dialog class="sheet sheet--sm" id="dlg-cancel-{{ $d }}" aria-labelledby="cancel-{{ $d }}-title">
    <header class="sheet__head">
      <div><p class="sheet__eyebrow">{{ $group->label(false) }}</p><h2 class="h3" id="cancel-{{ $d }}-title">Cancelar el {{ mb_strtolower(DAY_NAMES[$u['date']->dayOfWeekIso]) }} {{ fmt_day($u['date']) }}</h2></div>
      <button type="button" class="sheet__x" data-close aria-label="Cerrar">×</button>
    </header>
    <form method="post" action="/admin/sesiones/{{ $group->id }}/{{ $d }}/cancelar">
      @csrf
      <label class="field"><span>Motivo <small>lo leerán los alumnos</small></span><input type="text" name="reason" maxlength="250" minlength="4" required placeholder="El monitor está enfermo"></label>
      <p class="small muted">Se envía un email a los apuntados ese día y se les da una recuperación.</p>
      <div class="sheet__actions mt-s">
        <button type="button" class="btn btn--ghost" data-close>No cancelar</button>
        <button class="btn btn--danger" type="submit">Cancelar y avisar por email</button>
      </div>
    </form>
  </dialog>
  @endif
@endforeach
@endunless
@endsection
