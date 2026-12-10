@extends('layouts.admin', ['scripts' => ['bulk.js']])

@php
$params = request()->except('page', 'orden', 'dir');
$sortUrl = fn (string $k) => '/admin/alumnos?'.http_build_query(array_merge($params, ['orden' => $k, 'dir' => $sort === $k && $dir === 'asc' ? 'desc' : 'asc']));
$th = fn (string $k, string $label, string $class = '') => '<th class="'.$class.'" aria-sort="'.($sort === $k ? ($dir === 'asc' ? 'ascending' : 'descending') : 'none').'"><a class="th-sort" href="'.e($sortUrl($k)).'">'.$label.'</a></th>';
$active = collect(request()->except('page', 'orden', 'dir'))->filter(fn ($v) => $v !== null && $v !== '')->all();
@endphp

@section('content')
<div class="adm__head">
  <h1 class="h1">Alumnos</h1>
  <div class="actions">
    <a class="btn btn--ghost" href="/admin/alumnos?{{ http_build_query(array_merge(request()->except('page'), ['export' => 'xlsx'])) }}">@icon('download') Excel de alumnos</a>
    <a class="btn btn--ghost" href="/admin/alumnos?{{ http_build_query(array_merge(request()->except('page'), ['export' => 'xlsx', 'de' => 'titulares'])) }}">@icon('download') Excel de cuentas</a>
    <a class="btn btn--ghost" href="/admin/alumnos/revisar">@icon('list-check') Revisar datos</a>
    <a class="btn btn--ghost" href="/admin/alumnos/importar">@icon('upload') Importar</a>
    <a class="btn" href="/admin/alumnos/nuevo">@icon('plus') Nueva alta</a>
  </div>
</div>

<nav class="quick" aria-label="Filtros rápidos">
  @foreach ($quick as [$label, $f, $n])
    <a href="/admin/alumnos{{ $f ? '?'.http_build_query($f) : '' }}" {!! $active == $f ? 'aria-current="true"' : '' !!}>{{ $label }} <b>{{ $n }}</b></a>
  @endforeach
</nav>

<form class="filters" method="get">
  @if (request('orden'))<input type="hidden" name="orden" value="{{ $sort }}"><input type="hidden" name="dir" value="{{ $dir }}">@endif
  @if (request('nacimiento'))<input type="hidden" name="nacimiento" value="{{ request('nacimiento') }}">@endif
  @if (request('motivo'))<input type="hidden" name="motivo" value="{{ request('motivo') }}">@endif
  <input type="search" name="q" value="{{ request('q') }}" placeholder="Nombre, email, teléfono o documento…">
  <select name="estado" data-autosubmit>
    <option value="">En alta</option>
    @foreach (\App\Models\Student::STATUSES as $k => $v)<option value="{{ $k }}" @selected(request('estado') === $k)>{{ $v }}</option>@endforeach
    <option value="todos" @selected(request('estado') === 'todos')>Todos, con las bajas</option>
  </select>
  <select name="modalidad" data-autosubmit>
    <option value="">Modalidad</option>
    @foreach (config('school.modalities') as $k => $v)<option value="{{ $k }}" @selected(request('modalidad') === $k)>{{ $v }}</option>@endforeach
  </select>
  <select name="nivel" data-autosubmit>
    <option value="">Nivel</option>
    <option value="none" @selected(request('nivel') === 'none')>Sin nivel</option>
    @foreach ($levels as $l)<option value="{{ $l->id }}" @selected(request('nivel') == $l->id)>{{ $l->name }}</option>@endforeach
  </select>
  <select name="cuota" data-autosubmit>
    <option value="">Suscripción</option>
    @foreach (\App\Models\Subscription::STATUSES as $k => $v)<option value="{{ $k }}" @selected(request('cuota') === $k)>{{ $v }}</option>@endforeach
  </select>
  <select name="grupo" data-autosubmit>
    <option value="">Clase</option>
    <option value="none" @selected(request('grupo') === 'none')>Sin clase asignada</option>
    @foreach ($groups as $g)<option value="{{ $g->id }}" @selected(request('grupo') == $g->id)>{{ DAY_SHORT[$g->weekday] }} {{ substr($g->starts_at, 0, 5) }} · {{ modality_label($g->modality) }} {{ $g->level?->name }}</option>@endforeach
  </select>
  @if ($tags->isNotEmpty())
  <select name="etiqueta" data-autosubmit aria-label="Etiqueta">
    <option value="">Etiqueta</option>
    @foreach ($tags as $t)<option value="{{ $t }}" @selected(request('etiqueta') === $t)>{{ $t }}</option>@endforeach
  </select>
  @endif
  <select name="plan" data-autosubmit>
    <option value="">Pago</option>
    @foreach (config('school.period_labels') as $k => $v)<option value="{{ $k }}" @selected(request('plan') === $k)>{{ $v }}</option>@endforeach
  </select>
  <select name="clases" data-autosubmit>
    <option value="">Clases/semana</option>
    <option value="1" @selected(request('clases') === '1')>1 a la semana</option>
    <option value="2" @selected(request('clases') === '2')>2 a la semana</option>
  </select>
  <select name="edad" data-autosubmit>
    <option value="">Edad</option>
    <option value="menor" @selected(request('edad') === 'menor')>Menores</option>
    <option value="adulto" @selected(request('edad') === 'adulto')>Adultos</option>
  </select>
  <select name="tarjeta" data-autosubmit>
    <option value="">Tarjeta</option>
    <option value="si" @selected(request('tarjeta') === 'si')>Con tarjeta</option>
    <option value="no" @selected(request('tarjeta') === 'no')>Sin tarjeta</option>
    <option value="caduca" @selected(request('tarjeta') === 'caduca')>Caduca pronto</option>
  </select>
  @if ($discounts->isNotEmpty())
  <select name="descuento" data-autosubmit aria-label="Descuento">
    <option value="">Descuento</option>
    <option value="si" @selected(request('descuento') === 'si')>Con descuento</option>
    @foreach ($discounts as $d)<option value="{{ $d->id }}" @selected(request('descuento') == $d->id)>{{ $d->label() }}</option>@endforeach
  </select>
  @endif
  <label class="filters__date">Alta desde <input type="date" name="desde" value="{{ request('desde') }}" data-autosubmit></label>
  <div class="filters__end">
    @if (count(request()->except('page')))<a class="btn btn--ghost" href="/admin/alumnos">@icon('x') Quitar filtros</a>@endif
    <button class="btn" type="submit">@icon('search') Buscar</button>
  </div>
</form>
@if (session('import_skipped'))
<details class="card imp__skipped">
  <summary>{{ count(session('import_skipped')) }} {{ count(session('import_skipped')) === 1 ? 'fila no se importó' : 'filas no se importaron' }}</summary>
  <ul class="small">@foreach (session('import_skipped') as $m)<li>{{ $m }}</li>@endforeach</ul>
</details>
@endif

<form method="post" action="/admin/alumnos/bloque" data-bulk data-bulk-total="{{ $students->total() }}">
  @csrf
  <input type="hidden" name="filtro" value="{{ http_build_query($active) }}">
  <input type="hidden" name="todos" value="0" data-bulk-all>

  <div class="listmeta">
    <span>{{ $students->total() }} {{ $students->total() === 1 ? 'alumno' : 'alumnos' }}@if ($students->hasPages()) · página {{ $students->currentPage() }} de {{ $students->lastPage() }}@endif</span>
    @if ($inLeave)
      <span>Además, {{ $inLeave }} {{ $inLeave === 1 ? 'coincidencia' : 'coincidencias' }} entre los que están de baja. <a href="/admin/alumnos?{{ http_build_query(array_merge(request()->except('page'), ['estado' => 'todos'])) }}">Ver también las bajas</a></span>
    @else
      <span class="muted">Marca alumnos para asignarles clase, etiquetarlos o avisarles a la vez.</span>
    @endif
  </div>

  <div class="card">
    <div class="tablewrap">
      <table class="table table--pick">
        <thead><tr>
          <th class="t-pick"><input type="checkbox" data-bulk-page aria-label="Marcar todos los de esta página"></th>
          {!! $th('nombre', 'Alumno') !!}<th>Cuenta</th><th>Modalidad</th><th>Clases</th>{!! $th('estado', 'Estado') !!}{!! $th('cuota', 'Cuota', 'num') !!}
        </tr></thead>
        <tbody>
          @forelse ($students as $s)
            @php $sub = $s->subscription; @endphp
            <tr>
              <td class="t-pick"><input type="checkbox" name="ids[]" value="{{ $s->id }}" data-bulk-item aria-label="Marcar a {{ $s->fullName() }}"></td>
              <td class="t-name"><a href="/admin/alumnos/{{ $s->id }}"><strong>{{ $s->fullName() }}</strong></a><small>{{ $s->age() !== null ? $s->age().' años' : 'Sin fecha de nacimiento' }}{{ $s->isMinor() ? ' · menor' : '' }}@foreach ($s->tags ?? [] as $t) <span class="tag tag--label tag--xs">{{ $t }}</span>@endforeach</small></td>
              <td class="t-mail"><a href="/admin/alumnos/{{ $s->id }}?tab=acceso" title="{{ $s->guardian->email }}">{{ $s->guardian->email }}</a><small>{{ $s->guardian->phone }}@unless ($s->guardian->hasCard() || $s->status === 'cancelled'){{ $s->guardian->phone ? ' · ' : '' }}Sin tarjeta @endunless</small></td>
              <td class="t-nowrap">{{ ucfirst(str_replace('Patinaje ', '', modality_label($s->modality))) }}<small>{{ $s->level?->name ?? 'Sin nivel' }}</small></td>
              <td class="t-nowrap">@if ($s->groups->isEmpty())<span class="muted">—</span>@else{{ $s->groups->sortBy('weekday')->map(fn ($g) => DAY_SHORT[$g->weekday].' '.substr($g->starts_at, 0, 5))->join(' · ') }}@endif</td>
              <td><span class="tag tag--{{ $s->status }}">{{ $s->statusLabel() }}</span>@if ($sub && in_array($sub->status, ['past_due', 'paused'], true))<small><span class="tag tag--{{ $sub->status }} tag--xs">{{ $sub->statusLabel() }}</span></small>@elseif ($sub?->ends_on && $s->status !== 'cancelled')<small>Baja el {{ fmt_date($sub->ends_on) }}</small>@elseif ($s->status === 'cancelled' && $s->cancel_reason)<small>{{ \App\Models\Student::LEAVE_REASONS[$s->cancel_reason] ?? '' }}</small>@endif</td>
              <td class="num">@if ($sub && $s->status !== 'cancelled'){{ money($sub->amount_cents) }}<small>{{ $sub->weekly }}/sem · {{ config('school.period_labels')[$sub->period] ?? $sub->period }}@if ($sub->discount_id && $sub->discount) · <span title="{{ $sub->discount->name }}">{{ $sub->discount->valueLabel() }}</span>@endif</small>@else<span class="muted">—</span>@endif</td>
            </tr>
          @empty
            <tr><td colspan="7" class="muted">No hay alumnos con estos filtros.</td></tr>
          @endforelse
        </tbody>
      </table>
    </div>
    {{ $students->links('partials.pager') }}
  </div>

  {{-- Barra de acciones: aparece al marcar alumnos --}}
  <div class="bulkbar" data-bulk-bar hidden>
    <div class="bulkbar__n"><strong data-bulk-count>0</strong> <span data-bulk-noun>alumnos marcados</span>
      @if ($students->hasPages())<button type="button" class="link" data-bulk-everything>Marcar los {{ $students->total() }} de este filtro</button>@endif
      <button type="button" class="link" data-bulk-none>Desmarcar</button>
    </div>
    <div class="bulkbar__act">
      <button type="button" class="btn btn--sm" data-dialog="dlg-bulk-clase">@icon('arrow-right') Asignar clase y nivel</button>
      <button type="button" class="btn btn--sm btn--ghost" data-dialog="dlg-bulk-etiqueta">@icon('tag') Etiqueta</button>
      <button type="button" class="btn btn--sm btn--ghost" data-dialog="dlg-bulk-descuento">@icon('percent') Descuento</button>
      <button type="button" class="btn btn--sm btn--ghost" data-dialog="dlg-bulk-tarjeta">@icon('card') Pedir tarjeta</button>
      <button type="submit" class="btn btn--sm btn--ghost" name="action" value="aviso" formnovalidate>@icon('megaphone') Escribir aviso</button>
    </div>
  </div>

  <dialog class="sheet sheet--sm" id="dlg-bulk-clase" aria-labelledby="bulk-clase-title">
    <header class="sheet__head">
      <div><p class="sheet__eyebrow"><span data-bulk-count>0</span> <span data-bulk-noun>alumnos marcados</span></p><h2 class="h3" id="bulk-clase-title">Asignar clase y nivel</h2></div>
      <button type="button" class="sheet__x" data-close aria-label="Cerrar">×</button>
    </header>
    <label class="field"><span>Clase fija</span>
      <select name="group_id"><option value="">No cambiar</option>@foreach ($groups as $g)<option value="{{ $g->id }}">{{ $g->label() }} · {{ $g->active_students_count }}/{{ $g->capacity }}</option>@endforeach</select></label>
    <label class="field"><span>Nivel</span>
      <select name="level_id"><option value="">No cambiar</option>@foreach ($levels as $l)<option value="{{ $l->id }}">{{ $l->name }}</option>@endforeach</select></label>
    <p class="small muted">Con tarifa de 1 clase a la semana se sustituye la clase que tengan. Con tarifa de 2, se añade si les queda hueco; si no, te decimos quién se queda igual. Solo se añaden los de la misma modalidad que la clase.</p>
    <p class="small muted">No se envía ningún email. Si quieres avisarles, usa después «Escribir aviso».</p>
    <div class="sheet__actions mt-s">
      <button type="button" class="btn btn--ghost" data-close>Cancelar</button>
      <button class="btn" type="submit" name="action" value="clase">@icon('arrow-right') Asignar</button>
    </div>
  </dialog>

  <dialog class="sheet sheet--sm" id="dlg-bulk-etiqueta" aria-labelledby="bulk-tag-title">
    <header class="sheet__head">
      <div><p class="sheet__eyebrow"><span data-bulk-count>0</span> <span data-bulk-noun>alumnos marcados</span></p><h2 class="h3" id="bulk-tag-title">Etiqueta</h2></div>
      <button type="button" class="sheet__x" data-close aria-label="Cerrar">×</button>
    </header>
    <label class="field"><span>Etiqueta</span><input type="text" name="tag" maxlength="40" list="bulk-tags" placeholder="p. ej. Exhibición" autocomplete="off"></label>
    <datalist id="bulk-tags">@foreach ($tags as $t)<option value="{{ $t }}">@endforeach</datalist>
    <div class="radios"><label><input type="radio" name="tag_mode" value="add" checked><span>Poner</span></label><label><input type="radio" name="tag_mode" value="remove"><span>Quitar</span></label></div>
    <p class="small muted">Las etiquetas son solo para el equipo: sirven para filtrar el listado y para enviar avisos a un grupo.</p>
    <div class="sheet__actions mt-s">
      <button type="button" class="btn btn--ghost" data-close>Cancelar</button>
      <button class="btn" type="submit" name="action" value="etiqueta">@icon('check') Aplicar</button>
    </div>
  </dialog>

  <dialog class="sheet sheet--sm" id="dlg-bulk-descuento" aria-labelledby="bulk-disc-title">
    <header class="sheet__head">
      <div><p class="sheet__eyebrow"><span data-bulk-count>0</span> <span data-bulk-noun>alumnos marcados</span></p><h2 class="h3" id="bulk-disc-title">Descuento en la cuota</h2></div>
      <button type="button" class="sheet__x" data-close aria-label="Cerrar">×</button>
    </header>
    @if ($discounts->isEmpty())
      <p>Todavía no hay ningún tipo de descuento. Créalo primero en <a href="/admin/ajustes">Tarifas y condiciones</a> (por ejemplo, «Hermanos» con un 10 %).</p>
      <div class="sheet__actions mt-s"><button type="button" class="btn" data-close>Entendido</button></div>
    @else
      <label class="field"><span>Descuento</span>
        <select name="discount_id"><option value="">Quitar el que tengan</option>@foreach ($discounts as $d)<option value="{{ $d->id }}" @selected($loop->first && ! $d->isSpent()) @disabled($d->isSpent())>{{ $d->optionLabel() }}</option>@endforeach</select></label>
      <label class="field"><span>Hasta <small>opcional y solo para los recurrentes; después vuelve a la tarifa normal</small></span><input type="date" name="discount_until" min="{{ today()->toDateString() }}"></label>
      <p class="small muted">Se resta de la tarifa de cada uno y vale desde su próxima cuota (si es de una sola vez, solo en esa); lo ya cobrado no cambia. Los que están de baja se quedan igual.</p>
      <p class="small muted">No se envía ningún email.</p>
      <div class="sheet__actions mt-s">
        <button type="button" class="btn btn--ghost" data-close>Cancelar</button>
        <button class="btn" type="submit" name="action" value="descuento">@icon('check') Aplicar</button>
      </div>
    @endif
  </dialog>

  <dialog class="sheet sheet--sm" id="dlg-bulk-tarjeta" aria-labelledby="bulk-card-title">
    <header class="sheet__head">
      <div><p class="sheet__eyebrow"><span data-bulk-count>0</span> <span data-bulk-noun>alumnos marcados</span></p><h2 class="h3" id="bulk-card-title">Pedir que guarden la tarjeta</h2></div>
      <button type="button" class="sheet__x" data-close aria-label="Cerrar">×</button>
    </header>
    <p>Prepararemos un email para las cuentas de estos alumnos que <strong>no tienen tarjeta guardada</strong>, con un botón que les lleva a guardarla en su app.</p>
    <p class="small muted">Todavía no se envía nada: primero verás la lista de cuentas y el texto, y lo envías tú desde ahí.</p>
    <div class="sheet__actions mt-s">
      <button type="button" class="btn btn--ghost" data-close>Cancelar</button>
      <button class="btn" type="submit" name="action" value="tarjeta">@icon('megaphone') Preparar aviso</button>
    </div>
  </dialog>
</form>
@endsection
