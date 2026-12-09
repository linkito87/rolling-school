@extends('layouts.admin')

@section('content')
<div class="adm__head">
  <h1 class="h1">Alumnos</h1>
  <div class="actions">
    <a class="btn btn--ghost" href="/admin/alumnos?{{ http_build_query(array_merge(request()->except('page'), ['export' => 'xlsx'])) }}">Excel de alumnos</a>
    <a class="btn btn--ghost" href="/admin/alumnos?{{ http_build_query(array_merge(request()->except('page'), ['export' => 'xlsx', 'de' => 'titulares'])) }}">Excel de titulares</a>
    <a class="btn" href="/admin/alumnos/nuevo">Nuevo alumno</a>
  </div>
</div>

<form class="filters" method="get">
  <input type="search" name="q" value="{{ request('q') }}" placeholder="Nombre, email del titular…">
  <select name="estado" data-autosubmit>
    <option value="">Todos los estados</option>
    @foreach (\App\Models\Student::STATUSES as $k => $v)<option value="{{ $k }}" @selected(request('estado') === $k)>{{ $v }}</option>@endforeach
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
  <label class="filters__date">Alta desde <input type="date" name="desde" value="{{ request('desde') }}" data-autosubmit></label>
  <div class="filters__end">
    @if (count(request()->except('page')))<a class="btn btn--ghost" href="/admin/alumnos">Quitar filtros</a>@endif
    <button class="btn" type="submit">Buscar</button>
  </div>
</form>
<div class="listmeta"><span>{{ $students->total() }} {{ $students->total() === 1 ? 'alumno' : 'alumnos' }}</span></div>

<div class="card">
  <div class="tablewrap">
    <table class="table">
      <thead><tr><th>Alumno</th><th>Titular</th><th>Modalidad · nivel</th><th>Clases</th><th>Estado</th><th>Suscripción</th><th class="num">Cuota</th></tr></thead>
      <tbody>
        @forelse ($students as $s)
          <tr>
            <td><a href="/admin/alumnos/{{ $s->id }}"><strong>{{ $s->fullName() }}</strong></a><small>{{ $s->age() !== null ? $s->age().' años' : '' }}{{ $s->isMinor() ? ' · menor' : '' }}</small></td>
            <td><a href="/admin/titulares/{{ $s->guardian_id }}">{{ $s->guardian->displayName() }}</a><small>{{ $s->guardian->email }}</small></td>
            <td>{{ modality_label($s->modality) }}<small>{{ $s->level?->name ?? 'Sin nivel' }}</small></td>
            <td>@forelse ($s->groups as $g)<small>{{ DAY_SHORT[$g->weekday] }} {{ substr($g->starts_at, 0, 5) }}</small>@empty<small>—</small>@endforelse</td>
            <td><span class="tag tag--{{ $s->status }}">{{ $s->statusLabel() }}</span></td>
            <td>@if ($s->subscription)<span class="tag tag--{{ $s->subscription->status }}">{{ $s->subscription->statusLabel() }}</span><small>{{ $s->subscription->planLabel() }}</small>@endif</td>
            <td class="num">{{ $s->subscription ? money($s->subscription->amount_cents) : '—' }}</td>
          </tr>
        @empty
          <tr><td colspan="7" class="muted">No hay alumnos con estos filtros.</td></tr>
        @endforelse
      </tbody>
    </table>
  </div>
  {{ $students->links('partials.pager') }}
</div>
@endsection
