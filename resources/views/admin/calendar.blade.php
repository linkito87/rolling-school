@extends('layouts.admin', ['scripts' => ['schedule.js']])

@php
  $q = fn (array $over) => '/admin/calendario?'.http_build_query(array_filter(array_merge(request()->only('modalidad'), ['vista' => $view, 'fecha' => $date->toDateString()], $over)));
  $ppm = 1.15; // píxeles por minuto en la vista semana
  $evData = function (array $o) {
      $g = $o['group']; $d = $o['date']->toDateString();
      return [
          'data-ev' => '', 'data-title' => modality_label($g->modality).' · '.($g->level?->name ?? 'Todos los niveles'),
          'data-when' => DAY_NAMES[$o['date']->dayOfWeekIso].' '.fmt_date($o['date']).' · '.$g->time(),
          'data-meta' => trim(($o['monitor']?->displayName() ?? 'Sin monitor').($o['substituted'] ? ' (sustituye a '.($g->monitor?->displayName() ?? 'su monitor').')' : '').($g->location ? ' · '.$g->location : '')),
          'data-booked' => $o['booked'].'/'.$g->capacity, 'data-state' => $o['state'], 'data-reason' => (string) $o['reason'],
          'data-edit' => '/admin/clases/'.$g->id, 'data-roll' => '/admin/sesiones/'.$g->id.'/'.$d,
          'data-cancel' => '/admin/sesiones/'.$g->id.'/'.$d.'/cancelar', 'data-restore' => '/admin/sesiones/'.$g->id.'/'.$d.'/reactivar',
          'data-past' => $o['date']->lt(today()) ? '1' : '',
      ];
  };
  $attrs = fn (array $a) => collect($a)->map(fn ($v, $k) => $k.'="'.e($v).'"')->implode(' ');
  $stateLabel = ['holiday' => 'Festivo', 'cancelled' => 'Cancelada'];
@endphp

@section('content')
<div class="adm__head">
  <h1 class="h1">Calendario</h1>
  <div class="adm__actions">
    <button class="btn btn--ghost" type="button" data-dialog="dlg-cancel">@icon('calendar-x') Cancelar una clase</button>
    <button class="btn" type="button" data-open="dlg-holiday">@icon('plus') Añadir festivo</button>
  </div>
</div>
<p class="listmeta"><span>Aquí se ve qué hay cada día. Pon los festivos y las vacaciones, o cancela una clase de un día concreto. Las clases de cada semana (modalidad, nivel, días y hora) se crean en <a href="/admin/clases">Clases</a>.</span></p>

<div class="cal__bar">
  <nav class="seg" aria-label="Vista">
    <a href="{{ $q(['vista' => 'semana']) }}" @if ($view === 'semana') aria-current="page" @endif>Semana</a>
    <a href="{{ $q(['vista' => 'mes']) }}" @if ($view === 'mes') aria-current="page" @endif>Mes</a>
  </nav>
    @php
      $step = $view === 'semana' ? 'week' : 'month';
      $prev = $view === 'semana' ? $date->copy()->subWeek() : $date->copy()->subMonthNoOverflow();
      $next = $view === 'semana' ? $date->copy()->addWeek() : $date->copy()->addMonthNoOverflow();
      $label = $view === 'semana'
        ? $week['from']->translatedFormat('j').($week['from']->month !== $week['to']->month ? ' '.$week['from']->translatedFormat('M') : '').' – '.$week['to']->translatedFormat('j M Y')
        : ucfirst($month['first']->translatedFormat('F Y'));
    @endphp
    <div class="cal__nav">
      <a class="btn btn--ghost btn--icon" href="{{ $q(['fecha' => $prev->toDateString()]) }}" aria-label="{{ $view === 'semana' ? 'Semana anterior' : 'Mes anterior' }}">‹</a>
      <a class="btn btn--ghost" href="{{ $q(['fecha' => today()->toDateString()]) }}">Hoy</a>
      <a class="btn btn--ghost btn--icon" href="{{ $q(['fecha' => $next->toDateString()]) }}" aria-label="{{ $view === 'semana' ? 'Semana siguiente' : 'Mes siguiente' }}">›</a>
      <strong class="cal__label">{{ $label }}</strong>
    </div>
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
          <button type="button" class="wk__day" data-new-holiday="{{ $day['date']->toDateString() }}" title="Añadir festivo este día" aria-label="{{ fmt_date($day['date']) }}: añadir festivo"><span>{{ DAY_SHORT[$day['date']->dayOfWeekIso] }}</span><b>{{ $day['date']->day }}</b></button>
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
        <div class="wk__col {{ $day['date']->isToday() ? 'is-today' : '' }} {{ $day['holiday'] ? 'is-holiday' : '' }}">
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
  <p class="cal__hint">Pulsa una clase para ver quién vino ese día y corregir la asistencia, o para cancelarla (se avisa a los apuntados). Pulsa el número de un día para marcarlo como festivo.</p>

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
  <p class="cal__hint">Pulsa el número de un día para marcarlo como festivo (o el inicio de unas vacaciones). Pulsa una clase para ver quién vino ese día o para cancelarla.</p>

@endif

<div class="cal__side cal__side--2">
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
    <a class="btn btn--ghost" data-f-href="roll">@icon('list-check') Ver la lista y la asistencia de este día</a>
    <a class="btn btn--ghost" data-f-href="edit">@icon('eye') Abrir la clase y sus alumnos</a>
  </div>
  <form method="post" class="sheet__cancel" data-f-action="cancel" data-show-when="on">
    @csrf
    <label class="field"><span>Cancelar este día <small>el motivo se envía por email a los apuntados, que reciben una recuperación</small></span>
      <input type="text" name="reason" minlength="4" maxlength="250" required placeholder="La pista está ocupada por un evento"></label>
    <button class="btn btn--danger" type="submit">@icon('mail') Cancelar y avisar por email</button>
  </form>
  <form method="post" data-f-action="restore" data-show-when="cancelled" data-confirm-title="¿Reactivar esta clase?" data-confirm="No se avisa a nadie: díselo tú a los alumnos." data-confirm-ok="Reactivar" data-confirm-tone="neutral">
    @csrf<button class="btn btn--ghost" type="submit">@icon('undo') Reactivar este día</button>
  </form>
  <p class="small muted" data-show-when="holiday">Es festivo: no hay clase. Para quitarlo, usa la lista de festivos.</p>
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
    <div class="sheet__foot"><button type="button" class="btn btn--ghost" data-close>Cancelar</button><button class="btn" type="submit">@icon('check') Guardar festivo</button></div>
  </form>
</dialog>

{{-- Cancelar una clase eligiendo cuál y qué día --}}
<dialog class="sheet sheet--sm" id="dlg-cancel" aria-labelledby="cancel-title">
  <header class="sheet__head"><div><p class="sheet__eyebrow">Un día concreto</p><h2 class="h3" id="cancel-title">Cancelar una clase</h2></div><button type="button" class="sheet__x" data-close aria-label="Cerrar">×</button></header>
  <p class="small muted">Ese día no se da la clase. Se envía un email con el motivo a los apuntados y reciben una recuperación. Si son varios días seguidos, mejor añade un festivo.</p>
  <form method="post" action="/admin/calendario/cancelar">
    @csrf
    <label class="field"><span>Clase</span>
      <select name="group" required>
        <option value="">Elige la clase…</option>
        @foreach ($groups->groupBy('weekday') as $wd => $set)
          <optgroup label="{{ DAY_NAMES[$wd] }}">
            @foreach ($set as $g)<option value="{{ $g->id }}" @selected((int) old('group') === $g->id)>{{ $g->label() }}</option>@endforeach
          </optgroup>
        @endforeach
      </select></label>
    <label class="field"><span>Día <small>tiene que caer en el día de la semana de esa clase</small></span><input type="date" name="date" min="{{ today()->toDateString() }}" value="{{ old('date') }}" required></label>
    <label class="field"><span>Motivo <small>lo leerán las familias</small></span><input type="text" name="reason" minlength="4" maxlength="250" value="{{ old('reason') }}" required placeholder="La pista está ocupada por un evento"></label>
    <div class="sheet__foot"><button type="button" class="btn btn--ghost" data-close>Cancelar</button><button class="btn btn--danger" type="submit">@icon('mail') Cancelar y avisar por email</button></div>
  </form>
</dialog>

{{-- Detalle de un festivo --}}
<dialog class="sheet sheet--sm" id="dlg-hol" aria-labelledby="holi-title">
  <header class="sheet__head"><div><p class="sheet__eyebrow" data-f="hol-label"></p><h2 class="h3" id="holi-title" data-f="hol-name"></h2></div><button type="button" class="sheet__x" data-close aria-label="Cerrar">×</button></header>
  <p class="small muted">No hay clase en estos días.</p>
  <form method="post" data-hol-remove data-confirm-title="¿Quitar este festivo?" data-confirm="Las clases de esos días vuelven a estar activas. Se puede recuperar desde la Papelera." data-confirm-ok="Quitar festivo">
    @csrf<button class="btn btn--danger" type="submit">@icon('x') Quitar festivo</button>
  </form>
</dialog>
@endsection
