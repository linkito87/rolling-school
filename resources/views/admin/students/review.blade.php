@extends('layouts.admin', ['scripts' => ['bulk.js']])

@php $todo = $names->count() + $noBirth->count() + $stale->count() + $dupes->count() + ($noLevel ? 1 : 0); @endphp

@section('content')
<a class="back" href="/admin/alumnos">← Alumnos</a>
<div class="adm__head">
  <div><h1 class="h1">Revisar datos</h1></div>
</div>
<p class="listmeta"><span>Lo que quedó a medias al importar o al dar de alta deprisa. Nada se cambia solo: tú marcas y confirmas.</span></p>

@if (! $todo)
  <div class="card"><p class="muted" style="margin:0">Todo en orden: no hay nada que revisar.</p></div>
@endif

{{-- ================= Nombres ================= --}}
@if ($names->isNotEmpty())
<form method="post" action="/admin/alumnos/revisar/nombres" data-bulk data-bulk-total="{{ $names->count() }}" data-confirm-title="¿Corregir los nombres marcados?" data-confirm="Se guardan como aparecen en la columna «Quedaría». No se envía ningún email y el cambio queda en el historial de cada alumno." data-confirm-ok="Corregir nombres" data-confirm-tone="neutral">
  @csrf
  <section class="card crud" id="nombres">
    <div class="crud__head">
      <div><h2 class="h3">Nombres en mayúsculas o en minúsculas <span class="tag">{{ $names->count() }}</span></h2><p class="small muted">Así salen en los recibos, los emails y la app. A la derecha ves cómo quedarían. Marca los que quieras corregir; los nombres con mezcla de mayúsculas y minúsculas no se tocan.</p></div>
    </div>
    <div class="tablewrap"><table class="table table--pick">
      <thead><tr><th class="t-pick"><input type="checkbox" data-bulk-page aria-label="Marcar todos"></th><th>Ahora</th><th>Quedaría</th><th>Tipo</th></tr></thead>
      <tbody>
        @foreach ($names as $n)
          <tr>
            <td class="t-pick"><input type="checkbox" name="ids[]" value="{{ $n['key'] }}" data-bulk-item aria-label="Marcar {{ $n['now'] }}"></td>
            <td><a href="{{ $n['href'] }}">{{ $n['now'] }}</a></td>
            <td><strong>{{ $n['new'] }}</strong></td>
            <td><span class="tag">{{ $n['what'] }}</span></td>
          </tr>
        @endforeach
      </tbody>
    </table></div>
  </section>
  <div class="bulkbar" data-bulk-bar hidden>
    <div class="bulkbar__n"><strong data-bulk-count>0</strong> <span data-bulk-noun data-one="nombre marcado" data-many="nombres marcados">nombres marcados</span>
      <button type="button" class="link" data-bulk-none>Desmarcar</button>
    </div>
    <div class="bulkbar__act">
      <span class="small">No se envía ningún email.</span> <button type="submit" class="btn btn--sm">@icon('check') Corregir los marcados</button>
    </div>
  </div>
</form>
@endif

{{-- ================= Fecha de nacimiento ================= --}}
@if ($noBirth->isNotEmpty())
<form method="post" action="/admin/alumnos/revisar/nacimiento">
  @csrf
  <section class="card crud" id="nacimiento">
    <div class="crud__head">
      <div><h2 class="h3">Sin fecha de nacimiento <span class="tag">{{ $noBirth->count() }}</span></h2><p class="small muted">Sin ella no sabemos si es menor (y hace falta para el seguro). Rellena las que sepas y guarda; las que dejes vacías se quedan como están.</p></div>
      <button class="btn btn--sm" type="submit">@icon('check') Guardar fechas</button>
    </div>
    <div class="tablewrap"><table class="table">
      <thead><tr><th>Alumno</th><th>Cuenta</th><th>Estado</th><th>Fecha de nacimiento</th></tr></thead>
      <tbody>
        @foreach ($noBirth as $s)
          <tr>
            <td class="t-name"><a href="/admin/alumnos/{{ $s->id }}?tab=datos"><strong>{{ $s->fullName() }}</strong></a></td>
            <td class="t-mail">{{ $s->guardian?->email }}<small>{{ $s->guardian?->phone }}</small></td>
            <td><span class="tag tag--{{ $s->status }}">{{ $s->statusLabel() }}</span></td>
            <td><input type="date" name="birth[{{ $s->id }}]" value="{{ old('birth.'.$s->id) }}" max="{{ today()->subDay()->toDateString() }}" aria-label="Fecha de nacimiento de {{ $s->fullName() }}"></td>
          </tr>
        @endforeach
      </tbody>
    </table></div>
  </section>
</form>
@endif

{{-- ================= Sin nivel / niveles eliminados ================= --}}
@if ($noLevel || $stale->isNotEmpty())
<section class="card crud" id="niveles">
  <div class="crud__head">
    <div><h2 class="h3">Niveles <span class="tag">{{ $stale->count() + ($noLevel ? 1 : 0) }}</span></h2><p class="small muted">Alumnos sin nivel, y clases o alumnos que siguen con un nivel que ya eliminaste: cámbiales el nivel o recupera el nivel desde la Papelera.</p></div>
    @if ($stale->isNotEmpty())<a class="btn btn--sm btn--ghost" href="/admin/papelera">@icon('eye') Abrir la Papelera</a>@endif
  </div>
  <div class="tablewrap"><table class="table">
    <thead><tr><th>Qué</th><th>Detalle</th><th></th></tr></thead>
    <tbody>
      @if ($noLevel)
        <tr>
          <td class="t-name"><strong>{{ $noLevel }} {{ $noLevel === 1 ? 'alumno activo sin nivel' : 'alumnos activos sin nivel' }}</strong></td>
          <td class="muted">Márcalos en el listado y usa «Asignar clase y nivel».</td>
          <td class="t-right crud__act"><a class="btn btn--sm btn--ghost" href="/admin/alumnos?estado=active&nivel=none">@icon('eye') Ver en Alumnos</a></td>
        </tr>
      @endif
      @foreach ($stale as $r)
        <tr>
          <td class="t-name"><strong>{{ $r['name'] }}</strong><small>{{ $r['what'] }}</small></td>
          <td>Tiene el nivel eliminado «{{ $r['level']->name }}»</td>
          <td class="t-right crud__act"><a class="btn btn--sm btn--ghost" href="{{ $r['href'] }}">@icon('pencil') Cambiar nivel</a></td>
        </tr>
      @endforeach
    </tbody>
  </table></div>
</section>
@endif

{{-- ================= Posibles duplicados ================= --}}
@if ($dupes->isNotEmpty())
<section class="card crud" id="duplicados">
  <div class="crud__head">
    <div><h2 class="h3">Posibles duplicados <span class="tag">{{ $dupes->count() }}</span></h2><p class="small muted">Alumnos con el mismo nombre y apellidos. Puede ser la misma persona dada de alta dos veces: ábrelos, quédate con el bueno y elimina el otro (va a la Papelera).</p></div>
  </div>
  <div class="tablewrap"><table class="table">
    <thead><tr><th>Alumno</th><th>Cuenta</th><th>Estado</th><th>Alta</th></tr></thead>
    <tbody>
      @foreach ($dupes as $group)
        @foreach ($group as $s)
          <tr class="{{ $loop->first && ! $loop->parent->first ? 'is-group' : '' }}">
            <td class="t-name"><a href="/admin/alumnos/{{ $s->id }}"><strong>{{ $s->fullName() }}</strong></a><small>{{ $s->birthdate ? fmt_date($s->birthdate) : 'Sin fecha de nacimiento' }}</small></td>
            <td class="t-mail">{{ $s->guardian?->email }}</td>
            <td><span class="tag tag--{{ $s->status }}">{{ $s->statusLabel() }}</span></td>
            <td class="t-nowrap">{{ fmt_date($s->enrolled_on ?? $s->created_at) }}</td>
          </tr>
        @endforeach
      @endforeach
    </tbody>
  </table></div>
</section>
@endif
@endsection
