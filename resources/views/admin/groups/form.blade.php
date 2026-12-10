@extends('layouts.admin')

@section('content')
<a class="back" href="/admin/clases">← Clases</a>
<div class="adm__head"><h1 class="h1">{{ $group->exists ? $group->label() : 'Nueva clase' }}</h1></div>

<div class="adm__grid">
  <form method="post" action="/admin/clases{{ $group->exists ? '/'.$group->id : '' }}" class="card">
    @csrf
    <p class="field field--label"><span>Modalidad</span></p>
    <div class="radios">@foreach (config('school.modalities') as $k => $v)<label><input type="radio" name="modality" value="{{ $k }}" @checked(old('modality', $group->modality) === $k)><span>{{ $v }}</span></label>@endforeach</div>
    <p class="field field--label"><span>Día de la semana</span></p>
    <div class="daypick mb-field">@foreach (DAY_NAMES as $d => $n)<label><input type="radio" name="weekday" value="{{ $d }}" @checked((int) old('weekday', $group->weekday) === $d)><span>{{ $n }}</span></label>@endforeach</div>
    <div class="cols">
      <label class="field"><span>Empieza</span><input type="time" name="starts_at" value="{{ old('starts_at', substr((string) $group->starts_at, 0, 5)) }}" required></label>
      <label class="field"><span>Termina</span><input type="time" name="ends_at" value="{{ old('ends_at', substr((string) $group->ends_at, 0, 5)) }}" required></label>
      <label class="field"><span>Nivel</span><select name="level_id"><option value="">Todos los niveles</option>@foreach ($levels as $l)<option value="{{ $l->id }}" @selected(old('level_id', $group->level_id) == $l->id)>{{ $l->name }}</option>@endforeach</select></label>
      <label class="field"><span>Plazas</span><input type="number" name="capacity" min="1" max="200" value="{{ old('capacity', $group->capacity) }}" required></label>
      <label class="field"><span>Monitor</span><select name="monitor_id"><option value="">Sin asignar</option>@foreach ($monitors as $m)<option value="{{ $m->id }}" @selected(old('monitor_id', $group->monitor_id) == $m->id)>{{ $m->displayName() }}</option>@endforeach</select></label>
      <label class="field"><span>Sala / pista <small>opcional</small></span><input type="text" name="location" value="{{ old('location', $group->location) }}" maxlength="80"></label>
    </div>
    @if ($monitors->isEmpty())<p class="small muted">Para asignar monitores, añádelos primero en <a href="/admin/equipo">Equipo</a>.</p>@endif
    <div class="actions"><button class="btn" type="submit">{{ $group->exists ? 'Guardar' : 'Crear clase' }}</button></div>
  </form>

  @if ($group->exists)
    <div>
      <section class="card">
        <h2 class="h3">Alumnos fijos · {{ $students->where('status', 'active')->count() }}/{{ $group->capacity }}</h2>
        @forelse ($students as $s)
          <div class="row row--between" style="padding:.35rem 0;border-bottom:1px solid var(--line)">
            <a href="/admin/alumnos/{{ $s->id }}">{{ $s->fullName() }}</a>
            <span class="tag tag--{{ $s->status }}">{{ $s->level?->name ?? $s->statusLabel() }}</span>
          </div>
        @empty
          <p class="muted">Sin alumnos. Se asignan desde la ficha de cada alumno.</p>
        @endforelse
      </section>
      <section class="card">
        <h2 class="h3">Próximas fechas</h2>
        <p class="small muted">Para cancelar un día, escribe el motivo: se envía a los apuntados. Los festivos se ponen en el <a href="/admin/calendario">Calendario</a>.</p>
        @foreach ($upcoming as $u)
          @php $s = $u['session']; @endphp
          <div class="daterow">
            <a href="/monitor/clase/{{ $group->id }}/{{ $u['date']->toDateString() }}">{{ DAY_NAMES[$u['date']->dayOfWeekIso] }} {{ fmt_date($u['date']) }}</a>
            @if ($s?->cancelled)
              <span class="daterow__off"><span class="tag tag--ko">{{ $s->offLabel() }}</span>
                @unless ($s->holiday_id)
                  <form method="post" action="/admin/sesiones/{{ $group->id }}/{{ $u['date']->toDateString() }}/reactivar">@csrf<button class="link" type="submit">Reactivar</button></form>
                @endunless
              </span>
              @if ($s->cancel_reason)<small class="daterow__why">{{ $s->holiday_id ? $s->cancel_reason : 'Motivo: '.$s->cancel_reason }}</small>@endif
            @elseif ($group->active)
              <details class="daterow__cancel">
                <summary class="link link--danger">Cancelar…</summary>
                <form method="post" action="/admin/sesiones/{{ $group->id }}/{{ $u['date']->toDateString() }}/cancelar">
                  @csrf
                  <input type="text" name="reason" maxlength="250" minlength="4" required placeholder="Motivo (lo leerán los alumnos)" aria-label="Motivo">
                  <button class="btn btn--danger btn--sm" type="submit">Cancelar y avisar</button>
                </form>
              </details>
            @endif
          </div>
        @endforeach
      </section>

      <section class="card">
        <h2 class="h3">Estado de la clase</h2>
        @if ($group->active)
          <p class="small muted">Desactívala si deja de darse durante un tiempo (obras, falta de monitor…). Avisamos a sus alumnos con el motivo y se anulan las reservas futuras.</p>
          <form method="post" action="/admin/clases/{{ $group->id }}/disponibilidad" class="stack" data-confirm-title="¿Desactivar esta clase?" data-confirm="Avisaremos a sus alumnos con el motivo y se anularán las reservas futuras." data-confirm-ok="Desactivar y avisar">
            @csrf
            <label class="field"><span>Motivo</span><input type="text" name="reason" maxlength="250" minlength="4" required placeholder="Obras en la pista hasta enero"></label>
            <div class="actions"><button class="btn btn--danger" type="submit">Desactivar y avisar</button></div>
          </form>
        @else
          <p><span class="tag tag--ko">Desactivada</span> {{ $group->inactive_reason }}</p>
          <form method="post" action="/admin/clases/{{ $group->id }}/disponibilidad">@csrf<button class="btn" type="submit">Activar de nuevo</button></form>
        @endif
      </section>
      <form method="post" action="/admin/clases/{{ $group->id }}/eliminar" class="adm__danger" data-confirm-title="¿Eliminar esta clase?" data-confirm="Desaparecerá de los horarios. El historial de asistencia se conserva." data-confirm-ok="Eliminar clase">@csrf<button class="link link--danger" type="submit">Eliminar clase</button></form>
    </div>
  @endif
</div>
@endsection
