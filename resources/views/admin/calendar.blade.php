@extends('layouts.admin')

@section('content')
<div class="adm__head"><h1 class="h1">Calendario</h1></div>
<p class="small muted" style="margin:-8px 0 14px">Días sin clase. En un festivo no hay clase, no se puede reservar y no genera recuperación. Si cancelas una clase concreta, avisamos a los apuntados y los fijos reciben una recuperación que no cuenta en su límite.</p>

<div class="adm__grid">
  <div>
    <section class="card">
      <h2 class="h3">Festivos y vacaciones</h2>
      <div class="tablewrap"><table class="table">
        <thead><tr><th>Fechas</th><th>Nombre</th><th></th></tr></thead>
        <tbody>
          @forelse ($holidays as $h)
            <tr class="{{ $h->ends_on->lt(today()) ? 'is-past' : '' }}">
              <td class="nowrap">{{ $h->label() }}</td>
              <td>{{ $h->name }}</td>
              <td class="t-right">
                @unless ($h->ends_on->lt(today()))
                  <form method="post" action="/admin/calendario/festivos/{{ $h->id }}/borrar" data-confirm="¿Quitar «{{ $h->name }}»? Las clases de esos días vuelven a estar activas.">@csrf<button class="link link--danger" type="submit">Quitar</button></form>
                @endunless
              </td>
            </tr>
          @empty
            <tr><td colspan="3" class="muted">No hay festivos. Añade el primero abajo.</td></tr>
          @endforelse
        </tbody>
      </table></div>
      <form method="post" action="/admin/calendario/festivos" class="holform">
        @csrf
        <label class="field"><span>Nombre</span><input type="text" name="name" value="{{ old('name') }}" maxlength="120" placeholder="Navidad, Puente de mayo…" required></label>
        <label class="field"><span>Desde</span><input type="date" name="starts_on" value="{{ old('starts_on') }}" min="{{ today()->toDateString() }}" required></label>
        <label class="field"><span>Hasta <small>si es más de un día</small></span><input type="date" name="ends_on" value="{{ old('ends_on') }}" min="{{ today()->toDateString() }}"></label>
        <button class="btn" type="submit">Añadir festivo</button>
      </form>
    </section>

    <section class="card">
      <h2 class="h3">Clases canceladas <span class="tag">{{ $cancelled->count() }}</span></h2>
      @forelse ($cancelled as $s)
        <div class="offrow">
          <div><strong>{{ DAY_NAMES[$s->date->dayOfWeekIso] }} {{ fmt_date($s->date) }} · {{ substr($s->group->starts_at, 0, 5) }}</strong>
            <small>{{ modality_label($s->group->modality) }} · {{ $s->group->level?->name ?? 'Todos los niveles' }}</small>
            <small class="offrow__why">Motivo: {{ $s->cancel_reason ?: '—' }}</small></div>
          <form method="post" action="/admin/sesiones/{{ $s->class_group_id }}/{{ $s->date->toDateString() }}/reactivar" data-confirm="¿Reactivar esta clase? No se avisa a nadie: díselo tú a los alumnos.">@csrf<button class="btn btn--ghost btn--sm" type="submit">Reactivar</button></form>
        </div>
      @empty
        <p class="muted">No hay clases canceladas próximamente.</p>
      @endforelse
    </section>
  </div>

  <div>
    <section class="card">
      <h2 class="h3">Cancelar una clase</h2>
      <p class="small muted">Se envía el motivo por email a los alumnos fijos, a quien tenga una recuperación reservada y a las clases de prueba de ese día.</p>
      <form method="post" action="/admin/calendario/cancelar" class="stack">
        @csrf
        <label class="field"><span>Clase</span><select name="group" required><option value="">Elige la clase</option>@foreach ($groups as $g)<option value="{{ $g->id }}" @selected(old('group') == $g->id)>{{ $g->label() }}</option>@endforeach</select></label>
        <label class="field"><span>Fecha</span><input type="date" name="date" value="{{ old('date') }}" min="{{ today()->toDateString() }}" required></label>
        <label class="field"><span>Motivo <small>lo leerán los alumnos</small></span><textarea name="reason" rows="2" maxlength="250" minlength="4" required placeholder="La pista está ocupada por un evento.">{{ old('reason') }}</textarea></label>
        <div class="actions"><button class="btn btn--danger" type="submit">Cancelar y avisar</button></div>
      </form>
    </section>

    <section class="card">
      <h2 class="h3">Clases desactivadas <span class="tag">{{ $inactive->count() }}</span></h2>
      @forelse ($inactive as $g)
        <div class="offrow">
          <div><a href="/admin/clases/{{ $g->id }}"><strong>{{ $g->label() }}</strong></a>
            <small>{{ $g->active_students_count }} {{ $g->active_students_count === 1 ? 'alumno apuntado' : 'alumnos apuntados' }}</small>
            @if ($g->inactive_reason)<small class="offrow__why">Motivo: {{ $g->inactive_reason }}</small>@endif</div>
          <form method="post" action="/admin/clases/{{ $g->id }}/disponibilidad">@csrf<button class="btn btn--ghost btn--sm" type="submit">Activar</button></form>
        </div>
      @empty
        <p class="muted">Todas las clases están activas. Para desactivar una, entra en la clase.</p>
      @endforelse
    </section>
  </div>
</div>
@endsection
