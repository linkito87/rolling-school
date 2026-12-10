@extends('layouts.admin', ['scripts' => ['tabs.js', 'bulk.js']])

@php
$tabs = ['alumnos' => 'Alumnos', 'espera' => 'Lista de espera', 'fechas' => 'Fechas y asistencia', 'datos' => 'Datos de la clase'];
$tab = array_key_exists((string) request('tab'), $tabs) ? request('tab') : 'alumnos';
$enrolled = $students->where('status', 'active')->count();
@endphp

@section('content')
<a class="back" href="/admin/clases">← Clases</a>

<div class="adm__head">
  <div><p class="eyebrow">Clase</p><h1 class="h1">{{ $group->label() }}</h1></div>
  <div class="actions">
    @unless ($group->active)<span class="tag tag--ko">Desactivada</span>@endunless
    <a class="btn btn--ghost" href="/admin/alumnos?grupo={{ $group->id }}">@icon('eye') Ver en Alumnos</a>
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
      <a href="?tab={{ $k }}" role="tab" data-tab="{{ $k }}" aria-selected="{{ $tab === $k ? 'true' : 'false' }}">{{ $label }}@if ($k === 'alumnos')<b class="sf__count sf__count--soft">{{ $students->count() }}</b>@elseif ($k === 'espera' && $waitlist->isNotEmpty())<b class="sf__count {{ $enrolled < $group->capacity ? '' : 'sf__count--soft' }}">{{ $waitlist->count() }}</b>@endif</a>
    @endforeach
  </nav>

  {{-- ================= Alumnos ================= --}}
  <section class="sf__panel" data-panel="alumnos" role="tabpanel" @if ($tab !== 'alumnos') hidden @endif>
    <section class="card crud">
      <div class="crud__head">
        <div><h2 class="h3">Alumnos fijos <span class="tag">{{ $students->count() }}</span></h2><p class="small muted">Vienen cada semana a esta clase. Los que recuperan o hacen la prueba un día suelto no salen aquí: los ve el monitor al pasar lista.</p></div>
        <button type="button" class="btn btn--sm" data-dialog="dlg-add-students" @disabled(! $group->active)>@icon('plus') Añadir alumnos</button>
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
                <form method="post" action="/admin/clases/{{ $group->id }}/alumnos/{{ $s->id }}/quitar" data-confirm-title="¿Quitar a {{ $s->fullName() }} de esta clase?" data-confirm="Se queda sin esta clase fija. Sigue de alta y con su cuota. No se le envía ningún email." data-confirm-ok="Quitar de la clase">@csrf<button class="btn btn--sm btn--ghost btn--danger" type="submit">@icon('x') Quitar</button></form>
              </td>
            </tr>
          @empty
            <tr><td colspan="6" class="muted">Todavía no hay alumnos en esta clase.</td></tr>
          @endforelse
        </tbody>
      </table></div>
    </section>
  </section>

  {{-- ================= Lista de espera ================= --}}
  <section class="sf__panel" data-panel="espera" role="tabpanel" @if ($tab !== 'espera') hidden @endif>
    <section class="card crud">
      <div class="crud__head">
        <div><h2 class="h3">Lista de espera <span class="tag">{{ $waitlist->count() }}</span></h2><p class="small muted">Quien quiere entrar en esta clase cuando haya sitio, por orden de llegada. Puede ser un alumno que quiere cambiarse o alguien que todavía no lo es. Nada se envía solo: tú decides a quién avisar y a quién dar la plaza.</p></div>
        <button type="button" class="btn btn--sm" data-dialog="dlg-wait-add">@icon('plus') Añadir a la lista</button>
      </div>
      @if ($waitlist->isNotEmpty())
        <p class="crud__note small {{ $enrolled < $group->capacity ? '' : 'muted' }}">@if ($enrolled < $group->capacity)<strong>{{ $group->capacity - $enrolled === 1 ? 'Hay 1 plaza libre.' : 'Hay '.($group->capacity - $enrolled).' plazas libres.' }}</strong> Avisa al primero de la lista o dale la plaza.@else La clase está completa. Cuando alguien la deje, te lo recordamos en el Resumen.@endif</p>
      @endif
      <div class="tablewrap"><table class="table">
        <thead><tr><th>#</th><th>Persona</th><th>Contacto</th><th>Desde</th><th>Aviso</th><th></th></tr></thead>
        <tbody>
          @forelse ($waitlist as $w)
            <tr>
              <td class="muted">{{ $loop->iteration }}</td>
              <td class="t-name">@if ($w->student)<a href="/admin/alumnos/{{ $w->student->id }}"><strong>{{ $w->student->fullName() }}</strong></a><small>Alumno · {{ $w->student->groups->isEmpty() ? 'sin clase fija' : 'ahora '.$w->student->groups->map(fn ($g) => DAY_SHORT[$g->weekday].' '.substr($g->starts_at, 0, 5))->join(' · ') }}</small>@else<strong>{{ $w->name }}</strong><small>Todavía no es alumno</small>@endif @if ($w->note)<small>«{{ $w->note }}»</small>@endif</td>
              <td class="t-mail">{{ $w->contactEmail() ?: '—' }}<small>{{ $w->contactPhone() }}</small></td>
              <td class="t-nowrap">{{ fmt_date($w->created_at) }}</td>
              <td class="t-nowrap">@if ($w->notified_at)<span class="tag tag--ok">Avisado</span><small>{{ fmt_date($w->notified_at) }}</small>@else<span class="muted">Sin avisar</span>@endif</td>
              <td class="t-right crud__act">
                @if ($w->contactEmail())
                  <form method="post" action="/admin/clases/{{ $group->id }}/espera/{{ $w->id }}/avisar" data-confirm-title="¿Avisar a {{ $w->displayName() }}?" data-confirm="Le llegará un email a {{ $w->contactEmail() }} diciendo que hay una plaza libre en esta clase y que os responda si la quiere. No le da la plaza todavía." data-confirm-ok="Enviar email" data-confirm-tone="neutral">@csrf<button class="btn btn--sm btn--ghost" type="submit">@icon('mail') {{ $w->notified_at ? 'Avisar otra vez' : 'Avisar por email' }}</button></form>
                @endif
                @if ($w->student)
                  <button type="button" class="btn btn--sm" data-dialog="dlg-place-{{ $w->id }}">@icon('arrow-right') Dar la plaza</button>
                @else
                  <a class="btn btn--sm" href="/admin/alumnos/nuevo">@icon('plus') Nueva alta</a>
                @endif
                <form method="post" action="/admin/clases/{{ $group->id }}/espera/{{ $w->id }}/quitar" data-confirm-title="¿Quitar a {{ $w->displayName() }} de la lista de espera?" data-confirm="Deja de esperar plaza en esta clase. No se le envía ningún email." data-confirm-ok="Quitar de la lista">@csrf<button class="btn btn--sm btn--ghost btn--danger" type="submit">@icon('x') Quitar</button></form>
              </td>
            </tr>
          @empty
            <tr><td colspan="6" class="muted">Nadie espera plaza en esta clase.</td></tr>
          @endforelse
        </tbody>
      </table></div>
    </section>
  </section>

  {{-- ================= Próximas fechas ================= --}}
  <section class="sf__panel" data-panel="fechas" role="tabpanel" @if ($tab !== 'fechas') hidden @endif>
    <section class="card crud">
      <div class="crud__head">
        <div><h2 class="h3">Próximas fechas</h2><p class="small muted">Si un día da la clase otra persona, ponla de sustituto: ese día le sale en su app de monitores. Para cancelar un día, escribe el motivo: se envía por email a los apuntados y se les da una recuperación. Los festivos se ponen en <a href="/admin/calendario?vista=mes">Calendario</a>.</p></div>
      </div>
      <div class="tablewrap"><table class="table table--dates">
        <thead><tr><th>Fecha</th><th>Estado</th><th>Monitor</th><th></th></tr></thead>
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
            <td>@if ($s?->substitute){{ $s->substitute->displayName() }}<small>Sustituye a {{ $group->monitor?->displayName() ?? 'su monitor' }}</small>@else{{ $group->monitor?->displayName() ?? 'Sin asignar' }}@endif</td>
            <td class="t-right crud__act">
              <a class="btn btn--sm btn--ghost" href="/admin/sesiones/{{ $group->id }}/{{ $d }}">@icon('eye') Ver lista</a>
              @if (! $s?->cancelled && $group->active)<button type="button" class="btn btn--sm btn--ghost" data-dialog="dlg-sub-{{ $d }}">@icon('user') {{ $s?->substitute ? 'Cambiar sustituto' : 'Sustituto…' }}</button>@endif
              @if ($s?->cancelled)
                @unless ($s->holiday_id)<form method="post" action="/admin/sesiones/{{ $group->id }}/{{ $d }}/reactivar">@csrf<button class="btn btn--sm btn--ghost" type="submit">@icon('undo') Reactivar</button></form>@endunless
              @elseif ($group->active)
                <button type="button" class="btn btn--sm btn--ghost btn--danger" data-dialog="dlg-cancel-{{ $d }}">@icon('ban') Cancelar…</button>
              @endif
            </td>
          </tr>
        @endforeach
        </tbody>
      </table></div>
    </section>

    {{-- Días que ya pasaron: quién vino, para corregirlo --}}
    <section class="card crud">
      <div class="crud__head">
        <div><h2 class="h3">Días pasados</h2><p class="small muted">Las últimas semanas, con quién vino. Si a alguien se le marcó por error (o no se le marcó), abre el día y corrígelo.</p></div>
      </div>
      <div class="tablewrap"><table class="table table--dates">
        <thead><tr><th>Fecha</th><th>Lista</th><th>Asistencia</th><th></th></tr></thead>
        <tbody>
        @forelse ($past as $u)
          @php $s = $u['session']; $d = $u['date']->toDateString(); @endphp
          <tr>
            <td class="t-name"><strong>{{ DAY_NAMES[$u['date']->dayOfWeekIso] }} {{ fmt_date($u['date']) }}</strong><small>{{ $group->time() }}</small></td>
            <td>
              @if ($s?->cancelled)<span class="tag tag--ko">{{ $s->offLabel() }}</span>
              @elseif ($u['came'])<span class="tag tag--ok">Pasada</span>
              @else<span class="tag tag--pending">Sin pasar</span>@endif
            </td>
            <td>@if ($s?->cancelled || ! $u['came'])<span class="muted">—</span>@else{{ $u['came'] }} {{ $u['came'] === 1 ? 'alumno vino' : 'alumnos vinieron' }}@endif</td>
            <td class="t-right crud__act"><a class="btn btn--sm btn--ghost" href="/admin/sesiones/{{ $group->id }}/{{ $d }}">@icon('eye') Ver asistencia</a></td>
          </tr>
        @empty
          <tr><td colspan="4" class="muted">Esta clase aún no tiene días pasados.</td></tr>
        @endforelse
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
              <button class="btn btn--sm btn--danger" type="submit">@icon('mail') Desactivar y avisar por email</button>
            </form>
          @else
            <p><span class="tag tag--ko">Desactivada</span> {{ $group->inactive_reason }}</p>
            <form method="post" action="/admin/clases/{{ $group->id }}/disponibilidad">@csrf<button class="btn btn--sm" type="submit">@icon('undo') Activar de nuevo</button></form>
          @endif
        </section>
        <section class="card adm__danger">
          <h2 class="h3">Eliminar</h2>
          <p class="small muted">Deja de verse en el calendario y en las apps y va a la Papelera, donde se puede recuperar o eliminar para siempre. Antes hay que pasar a sus alumnos a otra clase.</p>
          <form method="post" action="/admin/clases/{{ $group->id }}/eliminar" data-confirm-title="¿Eliminar esta clase?" data-confirm="Deja de verse en el calendario y en las apps y va a la Papelera. Si alguien tenía reservada en ella una recuperación o una prueba, se libera y se le avisa por email." data-confirm-ok="Eliminar clase">@csrf<button class="link link--danger" type="submit">Eliminar clase</button></form>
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
        <button class="btn btn--ghost" type="submit" name="notify" value="0">@icon('plus') Añadir</button>
        <button class="btn" type="submit" name="notify" value="1">@icon('mail') Añadir y avisar por email</button>
      </div>
    @endif
  </form>
</dialog>

{{-- Lista de espera: añadir y dar plaza --}}
<dialog class="sheet sheet--sm" id="dlg-wait-add" aria-labelledby="wait-add-title">
  <header class="sheet__head">
    <div><p class="sheet__eyebrow">{{ $group->label() }}</p><h2 class="h3" id="wait-add-title">Añadir a la lista de espera</h2></div>
    <button type="button" class="sheet__x" data-close aria-label="Cerrar">×</button>
  </header>
  <form method="post" action="/admin/clases/{{ $group->id }}/espera">
    @csrf
    <label class="field"><span>Alumno de la escuela <small>si ya lo es</small></span>
      <select name="student_id"><option value="">No es alumno todavía</option>@foreach ($candidates as $c)<option value="{{ $c->id }}">{{ $c->fullName() }} · {{ $c->groups->isEmpty() ? 'sin clase fija' : $c->groups->map(fn ($g) => DAY_SHORT[$g->weekday].' '.substr($g->starts_at, 0, 5))->join(' · ') }}</option>@endforeach</select></label>
    <label class="field"><span>Nombre <small>si no es alumno</small></span><input type="text" name="name" maxlength="120" value="{{ old('name') }}"></label>
    <div class="sf__grid">
      <label class="field"><span>Teléfono <small>opcional</small></span><input type="tel" name="phone" maxlength="30" value="{{ old('phone') }}"></label>
      <label class="field"><span>Email <small>opcional</small></span><input type="email" name="email" maxlength="190" value="{{ old('email') }}"></label>
    </div>
    <label class="field"><span>Nota <small>opcional</small></span><input type="text" name="note" maxlength="190" value="{{ old('note') }}" placeholder="p. ej. Solo puede a partir de enero"></label>
    <p class="small muted">Si es alumno, usamos el email y el teléfono de su cuenta. No se envía ningún email al apuntarle.</p>
    <div class="sheet__actions mt-s">
      <button type="button" class="btn btn--ghost" data-close>Cancelar</button>
      <button class="btn" type="submit">@icon('plus') Añadir a la lista</button>
    </div>
  </form>
</dialog>
@foreach ($waitlist->whereNotNull('student_id') as $w)
  @continue(! $w->student)
  <dialog class="sheet sheet--sm" id="dlg-place-{{ $w->id }}" aria-labelledby="place-{{ $w->id }}-title">
    <header class="sheet__head">
      <div><p class="sheet__eyebrow">{{ $group->label() }}</p><h2 class="h3" id="place-{{ $w->id }}-title">Dar la plaza a {{ $w->student->fullName() }}</h2></div>
      <button type="button" class="sheet__x" data-close aria-label="Cerrar">×</button>
    </header>
    <form method="post" action="/admin/clases/{{ $group->id }}/espera/{{ $w->id }}/plaza">
      @csrf
      <p>Pasa a ser alumno fijo de esta clase y sale de la lista de espera.</p>
      <p class="small muted">@if (($w->student->subscription?->weekly ?? 1) > 1)Su tarifa es de {{ $w->student->subscription->weekly }} clases a la semana: se añade a las que tenga, si le queda hueco.@elseif ($w->student->groups->isNotEmpty())Su tarifa es de 1 clase a la semana: esta sustituye a la que tiene ahora ({{ $w->student->groups->map(fn ($g) => DAY_SHORT[$g->weekday].' '.substr($g->starts_at, 0, 5))->join(' · ') }}), que queda libre.@else Ahora no tiene clase fija.@endif @if ($enrolled >= $group->capacity) <strong>La clase está completa: quedará por encima del aforo.</strong>@endif</p>
      <div class="sheet__actions mt-s">
        <button class="btn btn--ghost" type="submit" name="notify" value="0">@icon('arrow-right') Dar la plaza</button>
        <button class="btn" type="submit" name="notify" value="1">@icon('mail') Dar la plaza y avisar por email</button>
      </div>
    </form>
  </dialog>
@endforeach

{{-- Sustituto de un día --}}
@foreach ($upcoming as $u)
  @php $s = $u['session']; $d = $u['date']->toDateString(); @endphp
  @if (! $s?->cancelled && $group->active)
  <dialog class="sheet sheet--sm" id="dlg-sub-{{ $d }}" aria-labelledby="sub-{{ $d }}-title">
    <header class="sheet__head">
      <div><p class="sheet__eyebrow">{{ $group->label(false) }}</p><h2 class="h3" id="sub-{{ $d }}-title">Quién da la clase el {{ mb_strtolower(DAY_NAMES[$u['date']->dayOfWeekIso]) }} {{ fmt_day($u['date']) }}</h2></div>
      <button type="button" class="sheet__x" data-close aria-label="Cerrar">×</button>
    </header>
    <form method="post" action="/admin/sesiones/{{ $group->id }}/{{ $d }}/sustituto">
      @csrf
      <label class="field"><span>Monitor ese día</span>
        <select name="substitute_id"><option value="">{{ $group->monitor ? $group->monitor->displayName().' (el habitual)' : 'Sin sustituto' }}</option>@foreach ($monitors->where('id', '!=', $group->monitor_id) as $m)<option value="{{ $m->id }}" @selected($s?->substitute_id === $m->id)>{{ $m->displayName() }}</option>@endforeach</select></label>
      <p class="small muted">Solo cambia ese día. Al sustituto le sale la clase en su app de monitores; a las familias no se les avisa.</p>
      <div class="sheet__actions mt-s">
        <button class="btn btn--ghost" type="submit" name="notify" value="0">@icon('check') Guardar</button>
        <button class="btn" type="submit" name="notify" value="1">@icon('mail') Guardar y avisar al sustituto</button>
      </div>
    </form>
  </dialog>
  @endif
@endforeach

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
        <button class="btn btn--danger" type="submit">@icon('mail') Cancelar y avisar por email</button>
      </div>
    </form>
  </dialog>
  @endif
@endforeach
@endsection
