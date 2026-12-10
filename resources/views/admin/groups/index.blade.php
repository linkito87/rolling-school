@extends('layouts.admin', ['scripts' => ['schedule.js']])

@php
  $q = fn (array $over) => '/admin/clases?'.http_build_query(array_filter(array_merge(request()->only('modalidad'), ['vista' => $view, 'fecha' => $date->toDateString()], $over)));
  $here = $q([]);
  $ppm = 1.15; // píxeles por minuto en la vista semana
  $evData = function (array $o) use ($here) {
      $g = $o['group']; $d = $o['date']->toDateString();
      return [
          'data-ev' => '', 'data-title' => modality_label($g->modality).' · '.($g->level?->name ?? 'Todos los niveles'),
          'data-when' => DAY_NAMES[$o['date']->dayOfWeekIso].' '.fmt_date($o['date']).' · '.$g->time(),
          'data-meta' => trim(($o['monitor']?->displayName() ?? 'Sin monitor').($o['substituted'] ? ' (sustituye a '.($g->monitor?->displayName() ?? 'su monitor').')' : '').($g->location ? ' · '.$g->location : '')),
          'data-booked' => $o['booked'].'/'.$g->capacity, 'data-state' => $o['state'], 'data-reason' => (string) $o['reason'],
          'data-edit' => '/admin/clases/'.$g->id, 'data-roll' => '/monitor/clase/'.$g->id.'/'.$d,
          'data-cancel' => '/admin/sesiones/'.$g->id.'/'.$d.'/cancelar', 'data-restore' => '/admin/sesiones/'.$g->id.'/'.$d.'/reactivar',
          'data-past' => $o['date']->lt(today()) ? '1' : '',
      ];
  };
  $attrs = fn (array $a) => collect($a)->map(fn ($v, $k) => $k.'="'.e($v).'"')->implode(' ');
  $stateLabel = ['holiday' => 'Festivo', 'cancelled' => 'Cancelada'];
@endphp

@section('content')
<div class="adm__head">
  <h1 class="h1">Clases y calendario</h1>
  <div class="adm__actions">
    <button class="btn btn--ghost" type="button" data-open="dlg-holiday">+ Festivo</button>
    <button class="btn" type="button" data-open="dlg-new">+ Nueva clase</button>
  </div>
</div>

<div class="cal__bar">
  <nav class="seg" aria-label="Vista">
    <a href="{{ $q(['vista' => 'semana']) }}" @if ($view === 'semana') aria-current="page" @endif>Semana</a>
    <a href="{{ $q(['vista' => 'mes']) }}" @if ($view === 'mes') aria-current="page" @endif>Mes</a>
    <a href="{{ $q(['vista' => 'lista']) }}" @if ($view === 'lista') aria-current="page" @endif>Listado</a>
  </nav>
  @if ($view !== 'lista')
    @php
      $step = $view === 'semana' ? 'week' : 'month';
      $prev = $view === 'semana' ? $date->copy()->subWeek() : $date->copy()->subMonthNoOverflow();
      $next = $view === 'semana' ? $date->copy()->addWeek() : $date->copy()->addMonthNoOverflow();
      $label = $view === 'semana'
        ? $week['from']->translatedFormat('j').($week['from']->month !== $week['to']->month ? ' '.$week['from']->translatedFormat('M') : '').' – '.$week['to']->translatedFormat('j M Y')
        : ucfirst($month['first']->translatedFormat('F Y'));
    @endphp
    <div class="cal__nav">
      <a class="btn btn--ghost btn--icon" href="{{ $q(['fecha' => $prev->toDateString()]) }}" aria-label="Anterior">‹</a>
      <a class="btn btn--ghost" href="{{ $q(['fecha' => today()->toDateString()]) }}">Hoy</a>
      <a class="btn btn--ghost btn--icon" href="{{ $q(['fecha' => $next->toDateString()]) }}" aria-label="Siguiente">›</a>
      <strong class="cal__label">{{ $label }}</strong>
    </div>
  @endif
  <form method="get" class="cal__filter">
    <input type="hidden" name="vista" value="{{ $view }}"><input type="hidden" name="fecha" value="{{ $date->toDateString() }}">
    <select name="modalidad" data-autosubmit aria-label="Modalidad">
      <option value="">Todas las modalidades</option>
      @foreach (config('school.modalities') as $k => $v)<option value="{{ $k }}" @selected(request('modalidad') === $k)>{{ $v }}</option>@endforeach
    </select>
  </form>
</div>

@if ($view === 'semana')
  @php $height = ($week['max'] - $week['min']) * $ppm; @endphp
  <div class="wkwrap">
  <div class="wk">
    <div class="wk__head">
      <div class="wk__corner"></div>
      @foreach ($week['days'] as $day)
        <div class="wk__dh {{ $day['date']->isToday() ? 'is-today' : '' }}">
          <span>{{ DAY_SHORT[$day['date']->dayOfWeekIso] }}</span><b>{{ $day['date']->day }}</b>
          @if ($day['holiday'])<button type="button" class="hchip" data-hol="{{ $day['holiday']->id }}" data-hol-name="{{ $day['holiday']->name }}" data-hol-label="{{ $day['holiday']->label() }}">{{ $day['holiday']->name }}</button>@endif
        </div>
      @endforeach
    </div>
    <div class="wk__body" style="height: {{ $height }}px">
      <div class="wk__times">
        @for ($m = $week['min']; $m < $week['max']; $m += 60)
          <span style="top: {{ ($m - $week['min']) * $ppm }}px">{{ sprintf('%02d:00', intdiv($m, 60)) }}</span>
        @endfor
      </div>
      @foreach ($week['days'] as $day)
        <div class="wk__col {{ $day['date']->isToday() ? 'is-today' : '' }} {{ $day['holiday'] ? 'is-holiday' : '' }}"
          data-slot data-weekday="{{ $day['date']->dayOfWeekIso }}" data-min="{{ $week['min'] }}" data-ppm="{{ $ppm }}" data-day-label="{{ DAY_NAMES[$day['date']->dayOfWeekIso] }}">
          @for ($m = $week['min'] + 60; $m < $week['max']; $m += 60)<i class="wk__line" style="top: {{ ($m - $week['min']) * $ppm }}px"></i>@endfor
          @foreach ($day['items'] as $o)
            @php $g = $o['group']; $top = ($o['start'] - $week['min']) * $ppm; $h = max(34, ($o['end'] - $o['start']) * $ppm - 3); $w = 100 / $o['lanes']; @endphp
            <button type="button" class="ev ev--{{ $g->modality }} is-{{ $o['state'] }}" {!! $attrs($evData($o)) !!}
              style="top: {{ $top }}px; height: {{ $h }}px; left: calc({{ $o['lane'] * $w }}% + 2px); width: calc({{ $w }}% - 4px)">
              <span class="ev__t">{{ substr($g->starts_at, 0, 5) }} · {{ $g->level?->name ?? 'Todos' }}</span>
              <span class="ev__m">{{ modality_label($g->modality) }}</span>
              @if ($o['state'] === 'on')<span class="ev__c">{{ $o['booked'] }}/{{ $g->capacity }}{{ $o['monitor'] ? ' · '.\Illuminate\Support\Str::before($o['monitor']->displayName(), ' ').($o['substituted'] ? ' (sust.)' : '') : '' }}</span>
              @else<span class="ev__c ev__off">{{ $stateLabel[$o['state']] }}</span>@endif
            </button>
          @endforeach
          @if ($day['date']->isToday() && now()->hour * 60 + now()->minute >= $week['min'] && now()->hour * 60 + now()->minute <= $week['max'])
            <i class="wk__now" style="top: {{ (now()->hour * 60 + now()->minute - $week['min']) * $ppm }}px"></i>
          @endif
        </div>
      @endforeach
    </div>
  </div>
  </div>
  <p class="cal__hint">Pulsa una clase para ver sus alumnos, cambiarla o cancelar ese día. Pulsa un hueco vacío para crear una clase a esa hora.</p>

@elseif ($view === 'mes')
  <div class="mo">
    <div class="mo__dow">@foreach (DAY_SHORT as $d)<span>{{ $d }}</span>@endforeach</div>
    @foreach ($month['weeks'] as $wk)
      <div class="mo__week">
        @foreach ($wk as $cell)
          @php $hol = $cell['holiday']; $showHol = $hol && ($cell['date']->isMonday() || $cell['date']->equalTo($hol->starts_on)); @endphp
          <div class="mo__cell {{ $cell['out'] ? 'is-out' : '' }} {{ $cell['date']->isToday() ? 'is-today' : '' }} {{ $hol ? 'is-holiday' : '' }}">
            <div class="mo__top">
              <button type="button" class="mo__num" data-new-holiday="{{ $cell['date']->toDateString() }}" title="Añadir festivo este día" aria-label="{{ fmt_date($cell['date']) }}: añadir festivo">{{ $cell['date']->day }}</button>
              @if ($showHol)<button type="button" class="hchip" data-hol="{{ $hol->id }}" data-hol-name="{{ $hol->name }}" data-hol-label="{{ $hol->label() }}">{{ $hol->name }}</button>@endif
            </div>
            @foreach (array_slice($cell['items'], 0, 4) as $o)
              <button type="button" class="pill pill--{{ $o['group']->modality }} is-{{ $o['state'] }}" {!! $attrs($evData($o)) !!}>
                <b>{{ substr($o['group']->starts_at, 0, 5) }}</b> {{ $o['group']->level?->name ?? modality_label($o['group']->modality) }}
              </button>
            @endforeach
            @if (count($cell['items']) > 4)
              <a class="mo__more" href="{{ $q(['vista' => 'semana', 'fecha' => $cell['date']->toDateString()]) }}">+{{ count($cell['items']) - 4 }} más</a>
            @endif
          </div>
        @endforeach
      </div>
    @endforeach
  </div>
  <p class="cal__hint">Pulsa el número de un día para marcarlo como festivo (o el inicio de unas vacaciones). Pulsa una clase para ver sus datos o cancelarla.</p>

@else
  <div class="filters">
    <span class="filters__label">Exportar a Excel</span>
    <div class="filters__end">
      <a class="btn btn--ghost" href="/admin/clases?{{ http_build_query(array_merge(request()->query(), ['export' => 'xlsx'])) }}">Excel de clases</a>
      <form method="get" action="/admin/exportar/asistencia" class="exportm">
        <input type="month" name="mes" value="{{ now()->format('Y-m') }}" aria-label="Mes a exportar">
        <button class="btn btn--ghost" type="submit">Excel de asistencia</button>
        <button class="btn btn--ghost" type="submit" formaction="/admin/exportar/ausencias">Excel de ausencias</button>
      </form>
    </div>
  </div>
  @if ($groups->isEmpty())
    <div class="empty"><h2 class="h3">Aún no hay clases</h2><p class="muted">Crea las clases semanales (día, hora, modalidad y nivel) para poder asignar alumnos.</p><button class="btn mt-s" type="button" data-open="dlg-new">Crear la primera clase</button></div>
  @else
    <div class="week-grid">
      @foreach (DAY_NAMES as $d => $name)
        @if ($byDay->has($d))
          <div class="week-grid__day">
            <h3>{{ $name }}</h3>
            @foreach ($byDay[$d] as $g)
              @php $pct = $g->capacity ? min(100, round($g->active_students_count / $g->capacity * 100)) : 0; @endphp
              <a class="gcard gcard--{{ $g->modality }} {{ $g->active ? '' : 'is-off' }}" href="/admin/clases/{{ $g->id }}">
                <strong>{{ $g->time() }}</strong>
                <small>{{ modality_label($g->modality) }} · {{ $g->level?->name ?? 'Todos los niveles' }}</small>
                <small>{{ $g->monitor?->displayName() ?? 'Sin monitor' }}{{ $g->location ? ' · '.$g->location : '' }}</small>
                <small>{{ $g->active_students_count }}/{{ $g->capacity }} alumnos{{ $g->waitlist_count ? ' · '.$g->waitlist_count.' en espera' : '' }}{{ $g->active ? '' : ' · desactivada' }}</small>
                <span class="capbar"><i class="{{ $pct >= 100 ? 'is-full' : '' }}" style="width: {{ $pct }}%"></i></span>
              </a>
            @endforeach
          </div>
        @endif
      @endforeach
    </div>
  @endif
@endif

<div class="cal__side">
  <section class="card">
    <h2 class="h3">Festivos y vacaciones <span class="tag">{{ $upcomingHolidays->count() }}</span></h2>
    @forelse ($upcomingHolidays as $h)
      <div class="offrow">
        <div><strong>{{ $h->name }}</strong><small>{{ $h->label() }}{{ $h->starts_on->equalTo($h->ends_on) ? '' : ' · '.($h->starts_on->diffInDays($h->ends_on) + 1).' días' }}</small></div>
        <form method="post" action="/admin/calendario/festivos/{{ $h->id }}/borrar" data-confirm-title="¿Quitar el festivo «{{ $h->name }}»?" data-confirm="Las clases de esos días vuelven a estar activas. Se puede recuperar desde la Papelera." data-confirm-ok="Quitar festivo">@csrf<button class="link link--danger" type="submit">Quitar</button></form>
      </div>
    @empty
      <p class="muted">No hay festivos próximos.</p>
    @endforelse
  </section>
  <section class="card">
    <h2 class="h3">Clases canceladas <span class="tag">{{ $cancelled->count() }}</span></h2>
    @forelse ($cancelled as $s)
      <div class="offrow">
        <div><strong>{{ DAY_NAMES[$s->date->dayOfWeekIso] }} {{ fmt_date($s->date) }} · {{ substr($s->group->starts_at, 0, 5) }}</strong>
          <small>{{ modality_label($s->group->modality) }} · {{ $s->group->level?->name ?? 'Todos los niveles' }}</small>
          <small class="offrow__why">Motivo: {{ $s->cancel_reason ?: '—' }}</small></div>
        <form method="post" action="/admin/sesiones/{{ $s->class_group_id }}/{{ $s->date->toDateString() }}/reactivar" data-confirm-title="¿Reactivar esta clase?" data-confirm="No se avisa a nadie: díselo tú a los alumnos." data-confirm-ok="Reactivar" data-confirm-tone="neutral">@csrf<button class="link" type="submit">Reactivar</button></form>
      </div>
    @empty
      <p class="muted">No hay clases canceladas próximamente.</p>
    @endforelse
  </section>
  <section class="card">
    <h2 class="h3">Clases desactivadas <span class="tag">{{ $inactive->count() }}</span></h2>
    @forelse ($inactive as $g)
      <div class="offrow">
        <div><a href="/admin/clases/{{ $g->id }}"><strong>{{ $g->label() }}</strong></a>
          <small>{{ $g->active_students_count }} {{ $g->active_students_count === 1 ? 'alumno' : 'alumnos' }}{{ $g->inactive_reason ? ' · '.$g->inactive_reason : '' }}</small></div>
        <form method="post" action="/admin/clases/{{ $g->id }}/disponibilidad">@csrf<button class="link" type="submit">Activar</button></form>
      </div>
    @empty
      <p class="muted">Todas las clases están activas.</p>
    @endforelse
  </section>
</div>

{{-- Clase concreta (se rellena desde la clase pulsada) --}}
<dialog class="sheet" id="dlg-ev" aria-labelledby="ev-title">
  <header class="sheet__head">
    <div><p class="sheet__eyebrow" data-f="when"></p><h2 class="h3" id="ev-title" data-f="title"></h2></div>
    <button type="button" class="sheet__x" data-close aria-label="Cerrar">×</button>
  </header>
  <p class="sheet__state" data-f="state" hidden></p>
  <dl class="sheet__facts">
    <div><dt>Monitor y sala</dt><dd data-f="meta"></dd></div>
    <div><dt>Plazas ocupadas</dt><dd data-f="booked"></dd></div>
  </dl>
  <div class="sheet__actions">
    <a class="btn btn--ghost" data-f-href="edit">Editar clase y alumnos</a>
  </div>
  <form method="post" class="sheet__cancel" data-f-action="cancel" data-show-when="on">
    @csrf
    <label class="field"><span>Cancelar este día <small>el motivo se envía a los apuntados</small></span>
      <input type="text" name="reason" minlength="4" maxlength="250" required placeholder="La pista está ocupada por un evento"></label>
    <button class="btn btn--danger" type="submit">Cancelar y avisar</button>
  </form>
  <form method="post" data-f-action="restore" data-show-when="cancelled" data-confirm-title="¿Reactivar esta clase?" data-confirm="No se avisa a nadie: díselo tú a los alumnos." data-confirm-ok="Reactivar" data-confirm-tone="neutral">
    @csrf<button class="btn btn--ghost" type="submit">Reactivar este día</button>
  </form>
  <p class="small muted" data-show-when="holiday">Es festivo: no hay clase. Para quitarlo, usa la lista de festivos.</p>
</dialog>

{{-- Nueva clase --}}
<dialog class="sheet" id="dlg-new" aria-labelledby="new-title">
  <header class="sheet__head"><h2 class="h3" id="new-title">Nueva clase semanal</h2><button type="button" class="sheet__x" data-close aria-label="Cerrar">×</button></header>
  <form method="post" action="/admin/clases">
    @csrf
    <input type="hidden" name="back" value="{{ $here }}">
    <p class="field"><span>Día</span></p>
    <div class="daypick">@foreach (DAY_NAMES as $d => $n)<label><input type="radio" name="weekday" value="{{ $d }}" @checked($d === 1) required><span>{{ \Illuminate\Support\Str::substr($n, 0, 3) }}</span></label>@endforeach</div>
    <div class="cols">
      <label class="field"><span>Empieza</span><input type="time" name="starts_at" value="18:00" step="300" required></label>
      <label class="field"><span>Termina</span><input type="time" name="ends_at" value="19:00" step="300" required></label>
    </div>
    <p class="field"><span>Modalidad</span></p>
    <div class="radios">@foreach (config('school.modalities') as $k => $v)<label><input type="radio" name="modality" value="{{ $k }}" @checked($loop->first) required><span>{{ $v }}</span></label>@endforeach</div>
    <div class="cols">
      <label class="field"><span>Nivel</span><select name="level_id"><option value="">Todos los niveles</option>@foreach ($levels as $l)<option value="{{ $l->id }}">{{ $l->name }}</option>@endforeach</select></label>
      <label class="field"><span>Plazas</span><input type="number" name="capacity" min="1" max="200" value="15" required></label>
      <label class="field"><span>Monitor</span><select name="monitor_id"><option value="">Sin asignar</option>@foreach ($monitors as $m)<option value="{{ $m->id }}">{{ $m->displayName() }}</option>@endforeach</select></label>
      <label class="field"><span>Sala / pista <small>opcional</small></span><input type="text" name="location" maxlength="80"></label>
    </div>
    <div class="sheet__foot"><button type="button" class="btn btn--ghost" data-close>Cancelar</button><button class="btn" type="submit">Crear clase</button></div>
  </form>
</dialog>

{{-- Festivo o vacaciones --}}
<dialog class="sheet" id="dlg-holiday" aria-labelledby="hol-title">
  <header class="sheet__head"><h2 class="h3" id="hol-title">Festivo o vacaciones</h2><button type="button" class="sheet__x" data-close aria-label="Cerrar">×</button></header>
  <p class="small muted">Esos días no hay clase, no se pueden reservar recuperaciones ni pruebas y no generan recuperación. A quien tuviera algo reservado se le avisa.</p>
  <form method="post" action="/admin/calendario/festivos">
    @csrf
    <label class="field"><span>Nombre</span><input type="text" name="name" maxlength="120" required placeholder="Navidad, Semana Santa, Vacaciones de verano…"></label>
    <div class="cols">
      <label class="field"><span>Desde</span><input type="date" name="starts_on" min="{{ today()->toDateString() }}" required data-hol-from></label>
      <label class="field"><span>Hasta <small>incluido</small></span><input type="date" name="ends_on" min="{{ today()->toDateString() }}" data-hol-to></label>
    </div>
    <p class="small muted" data-hol-days></p>
    <div class="sheet__foot"><button type="button" class="btn btn--ghost" data-close>Cancelar</button><button class="btn" type="submit">Guardar festivo</button></div>
  </form>
</dialog>

{{-- Detalle de un festivo --}}
<dialog class="sheet sheet--sm" id="dlg-hol" aria-labelledby="holi-title">
  <header class="sheet__head"><div><p class="sheet__eyebrow" data-f="hol-label"></p><h2 class="h3" id="holi-title" data-f="hol-name"></h2></div><button type="button" class="sheet__x" data-close aria-label="Cerrar">×</button></header>
  <p class="small muted">No hay clase en estos días.</p>
  <form method="post" data-hol-remove data-confirm-title="¿Quitar este festivo?" data-confirm="Las clases de esos días vuelven a estar activas. Se puede recuperar desde la Papelera." data-confirm-ok="Quitar festivo">
    @csrf<button class="btn btn--danger" type="submit">Quitar festivo</button>
  </form>
</dialog>
@endsection
