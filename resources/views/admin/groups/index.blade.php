@extends('layouts.admin')

@section('content')
<div class="adm__head">
  <h1 class="h1">Clases</h1>
  <div class="adm__actions">
    <a class="btn btn--ghost" href="/admin/clases?export=xlsx">@icon('download') Excel de clases</a>
    <a class="btn btn--ghost" href="/admin/calendario">@icon('calendar') Ver el calendario</a>
    <button class="btn" type="button" data-dialog="dlg-new">@icon('plus') Nueva clase</button>
  </div>
</div>
<p class="listmeta"><span>Las clases de cada semana, por modalidad y nivel, con los días en que se dan. Pulsa un día para ver sus alumnos. Se repiten solas todas las semanas, también la temporada que viene: no hay que generarlas. Los festivos, las vacaciones y cancelar un día concreto van en <a href="/admin/calendario">Calendario</a>.</span></p>

@foreach ($modalities as $key => $m)
  <section class="card crud" id="{{ $key }}">
    <div class="crud__head">
      <div>
        <h2 class="h3">{{ $m['label'] }} <span class="tag">{{ $m['rows']->count() }}</span></h2>
        <p class="small muted">@if ($m['classes']){{ $m['classes'] }} {{ $m['classes'] === 1 ? 'día de clase' : 'días de clase' }} a la semana · {{ $m['students'] }} {{ $m['students'] === 1 ? 'alumno activo' : 'alumnos activos' }}@else Todavía no hay clases de esta modalidad. @endif</p>
      </div>
      <button class="btn btn--sm" type="button" data-dialog="dlg-new-{{ $key }}">@icon('plus') Añadir clase</button>
    </div>
    @if ($m['rows']->isEmpty())
      <p class="crud__note muted">Añade la primera: elige el nivel, marca los días y pon la hora.</p>
    @else
      <div class="tablewrap"><table class="table">
        <thead><tr><th>Nivel y monitor</th><th>Horario</th><th>Días</th><th>Alumnos</th><th></th></tr></thead>
        <tbody>
          @foreach ($m['rows'] as $i => $r)
            @php $pct = $r['capacity'] ? min(100, round($r['booked'] / $r['capacity'] * 100)) : 0; @endphp
            <tr>
              <td class="t-name"><strong>{{ $r['level']?->name ?? 'Todos los niveles' }}</strong><small>{{ $r['monitors']->isEmpty() ? 'Sin monitor' : $r['monitors']->implode(', ') }}@if ($r['locations']->isNotEmpty()) · {{ $r['locations']->implode(', ') }}@endif</small></td>
              <td class="t-nowrap">{{ $r['time'] }}</td>
              <td>
                <div class="days">
                  @foreach (DAY_SHORT as $d => $short)
                    @forelse ($r['days'][$d] ?? [] as $g)
                      <a class="days__d is-on {{ $g->active ? '' : 'is-off' }}" href="/admin/clases/{{ $g->id }}" title="{{ DAY_NAMES[$d] }}: {{ $g->active_students_count }} de {{ $g->capacity }} plazas{{ $g->active ? '' : ' · desactivada' }}"><b>{{ $short }}</b><small>{{ $g->active_students_count }}/{{ $g->capacity }}</small></a>
                    @empty
                      <span class="days__d" aria-hidden="true"><b>{{ $short }}</b></span>
                    @endforelse
                  @endforeach
                </div>
              </td>
              <td class="t-cap">{{ $r['booked'] }} de {{ $r['capacity'] }}<span class="capbar"><i class="{{ $pct >= 100 ? 'is-full' : '' }}" style="width: {{ $pct }}%"></i></span>@if ($r['waiting'])<small>{{ $r['waiting'] }} en espera</small>@endif</td>
              <td class="t-right crud__act">
                <button class="btn btn--sm btn--ghost" type="button" data-dialog="dlg-slot-{{ $key }}-{{ $i }}">@icon('pencil') Días y hora</button>
                @if ($r['fixed'])
                  <button class="btn btn--sm btn--ghost btn--danger" type="button" data-dialog="dlg-del-{{ $key }}-{{ $i }}">@icon('trash') Eliminar</button>
                @else
                  <form method="post" action="/admin/clases/eliminar" data-confirm-title="¿Eliminar esta clase?" data-confirm="{{ $m['label'] }} · {{ $r['level']?->name ?? 'Todos los niveles' }}, {{ $r['daylist'] }} de {{ $r['time'] }}. Deja de verse en el calendario y en las apps y va a la Papelera, donde se puede recuperar o eliminar para siempre. Si alguien tenía reservada en ella una recuperación o una prueba, se libera y se le avisa por email." data-confirm-ok="Eliminar clase">
                    @csrf
                    @foreach ($r['ids'] as $id)<input type="hidden" name="ids[]" value="{{ $id }}">@endforeach
                    <button class="btn btn--sm btn--ghost btn--danger" type="submit">@icon('trash') Eliminar</button>
                  </form>
                @endif
              </td>
            </tr>
          @endforeach
        </tbody>
      </table></div>
    @endif
  </section>
@endforeach

{{-- Nueva clase: general y una por modalidad (ya elegida) --}}
@include('admin.groups._new', ['id' => 'dlg-new', 'preset' => null, 'autoopen' => request()->has('nueva') || old('capacity') !== null])
@foreach ($modalities as $key => $m)
  @include('admin.groups._new', ['id' => 'dlg-new-'.$key, 'preset' => $key])

  {{-- Días y hora de cada clase del listado --}}
  @foreach ($m['rows'] as $i => $r)
    <dialog class="sheet" id="dlg-slot-{{ $key }}-{{ $i }}" aria-labelledby="slot-{{ $key }}-{{ $i }}-title">
      <header class="sheet__head">
        <div><p class="sheet__eyebrow">{{ $m['label'] }} · {{ $r['level']?->name ?? 'Todos los niveles' }}</p><h2 class="h3" id="slot-{{ $key }}-{{ $i }}-title">Días y hora</h2></div>
        <button type="button" class="sheet__x" data-close aria-label="Cerrar">×</button>
      </header>
      <form method="post" action="/admin/clases/horario">
        @csrf
        @foreach ($r['ids'] as $id)<input type="hidden" name="ids[]" value="{{ $id }}">@endforeach
        <p class="field field--label"><span>Días de la semana</span></p>
        <div class="daypick mb-field">
          @foreach (DAY_SHORT as $d => $short)
            @php $set = $r['days'][$d] ?? collect(); $n = $set->sum('students_count'); @endphp
            @if ($n)
              {{-- Con alumnos: no se puede desmarcar aquí. --}}
              <label class="is-locked" title="{{ DAY_NAMES[$d] }}: {{ $n }} {{ $n === 1 ? 'alumno' : 'alumnos' }}. Para quitar este día, cambia antes a sus alumnos de clase."><input type="checkbox" checked disabled><span>{{ $short }} · {{ $n }}</span></label>
              <input type="hidden" name="days[]" value="{{ $d }}">
            @else
              <label><input type="checkbox" name="days[]" value="{{ $d }}" @checked($set->isNotEmpty())><span>{{ $short }}</span></label>
            @endif
          @endforeach
        </div>
        <div class="cols">
          <label class="field"><span>Empieza</span><input type="time" name="starts_at" value="{{ substr($r['first']->starts_at, 0, 5) }}" step="300" required></label>
          <label class="field"><span>Termina</span><input type="time" name="ends_at" value="{{ substr($r['first']->ends_at, 0, 5) }}" step="300" required></label>
        </div>
        <label class="field"><span>Nivel</span><select name="level_id"><option value="">Todos los niveles</option>@foreach ($levels as $l)<option value="{{ $l->id }}" @selected($r['first']->level_id === $l->id)>{{ $l->name }}</option>@endforeach
          @if ($r['level']?->trashed())<option value="{{ $r['level']->id }}" selected>{{ $r['level']->name }} (nivel eliminado)</option>@endif</select></label>
        <p class="small muted">Marcar un día nuevo crea esa clase con las mismas plazas, monitor y sala. Desmarcar un día lo manda a la Papelera; los días con alumnos (llevan el número) no se pueden quitar desde aquí. Plazas, monitor y sala se cambian abriendo cada día.</p>
        <p class="small muted">Si cambias la hora, «Guardar y avisar por email» prepara el aviso para las familias con alumnos activos en esta clase: lo revisas y lo envías tú. Con «Guardar» no se envía nada.</p>
        <div class="sheet__foot">
          <button type="button" class="btn btn--ghost" data-close>Cancelar</button>
          <button class="btn btn--ghost" type="submit" name="notify" value="1">@icon('mail') Guardar y avisar por email</button>
          <button class="btn" type="submit" name="notify" value="0">@icon('check') Guardar</button>
        </div>
      </form>
    </dialog>

    @if ($r['fixed'])
      {{-- Con alumnos fijos no se puede eliminar: se explica qué hacer antes. --}}
      <dialog class="sheet sheet--sm" id="dlg-del-{{ $key }}-{{ $i }}" aria-labelledby="del-{{ $key }}-{{ $i }}-title">
        <header class="sheet__head">
          <div><p class="sheet__eyebrow">{{ $m['label'] }} · {{ $r['level']?->name ?? 'Todos los niveles' }} · {{ $r['time'] }}</p><h2 class="h3" id="del-{{ $key }}-{{ $i }}-title">Antes hay que mover a sus alumnos</h2></div>
          <button type="button" class="sheet__x" data-close aria-label="Cerrar">×</button>
        </header>
        <p>Esta clase tiene {{ $r['fixed'] }} {{ $r['fixed'] === 1 ? 'alumno con clase fija' : 'alumnos con clase fija' }}. Para eliminarla, abre cada día y pásalos a otra clase:</p>
        <ul class="sf__list">
          @foreach ($r['days'] as $d => $set)
            @foreach ($set->filter->students_count as $g)
              <li><a href="/admin/clases/{{ $g->id }}">{{ DAY_NAMES[$d] }}</a> <span class="muted">{{ $g->students_count }} {{ $g->students_count === 1 ? 'alumno' : 'alumnos' }}</span></li>
            @endforeach
          @endforeach
        </ul>
        <p class="small muted">Si solo deja de darse un tiempo, no la elimines: abre el día y desactívala; conserva sus alumnos.</p>
        <div class="sheet__actions mt-s"><button type="button" class="btn" data-close>Entendido</button></div>
      </dialog>
    @endif
  @endforeach
@endforeach
@endsection
