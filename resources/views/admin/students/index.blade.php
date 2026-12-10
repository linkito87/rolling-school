@extends('layouts.admin')

@section('content')
<div class="adm__head">
  <h1 class="h1">Alumnos</h1>
  <div class="actions">
    <a class="btn btn--ghost" href="/admin/alumnos?{{ http_build_query(array_merge(request()->except('page'), ['export' => 'xlsx'])) }}">Excel de alumnos</a>
    <a class="btn btn--ghost" href="/admin/alumnos?{{ http_build_query(array_merge(request()->except('page'), ['export' => 'xlsx', 'de' => 'titulares'])) }}">Excel de cuentas</a>
    <a class="btn btn--ghost" href="/admin/alumnos/importar">Importar</a>
    <a class="btn" href="/admin/alumnos/nuevo">Nueva alta</a>
  </div>
</div>

<form class="filters" method="get">
  <input type="search" name="q" value="{{ request('q') }}" placeholder="Nombre, email de la cuenta…">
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
  <label class="filters__date">Alta desde <input type="date" name="desde" value="{{ request('desde') }}" data-autosubmit></label>
  <div class="filters__end">
    @if (count(request()->except('page')))<a class="btn btn--ghost" href="/admin/alumnos">Quitar filtros</a>@endif
    <button class="btn" type="submit">Buscar</button>
  </div>
</form>
@if (session('import_skipped'))
<details class="card imp__skipped">
  <summary>{{ count(session('import_skipped')) }} {{ count(session('import_skipped')) === 1 ? 'fila no se importó' : 'filas no se importaron' }}</summary>
  <ul class="small">@foreach (session('import_skipped') as $m)<li>{{ $m }}</li>@endforeach</ul>
</details>
@endif

<div class="listmeta"><span>{{ $students->total() }} {{ $students->total() === 1 ? 'alumno' : 'alumnos' }}</span></div>

<div class="card">
  <div class="tablewrap">
    <table class="table">
      <thead><tr><th>Alumno</th><th>Cuenta</th><th>Modalidad</th><th>Clases</th><th>Estado</th><th class="num">Cuota</th></tr></thead>
      <tbody>
        @forelse ($students as $s)
          @php $sub = $s->subscription; @endphp
          <tr>
            <td class="t-name"><a href="/admin/alumnos/{{ $s->id }}"><strong>{{ $s->fullName() }}</strong></a><small>{{ $s->age() !== null ? $s->age().' años' : 'Sin fecha de nacimiento' }}{{ $s->isMinor() ? ' · menor' : '' }}@foreach ($s->tags ?? [] as $t) <span class="tag tag--label tag--xs">{{ $t }}</span>@endforeach</small></td>
            <td class="t-mail"><a href="/admin/alumnos/{{ $s->id }}?tab=acceso" title="{{ $s->guardian->email }}">{{ $s->guardian->email }}</a><small>{{ $s->guardian->phone }}</small></td>
            <td class="t-nowrap">{{ ucfirst(str_replace('Patinaje ', '', modality_label($s->modality))) }}<small>{{ $s->level?->name ?? 'Sin nivel' }}</small></td>
            <td class="t-nowrap">@if ($s->groups->isEmpty())<span class="muted">—</span>@else{{ $s->groups->sortBy('weekday')->map(fn ($g) => DAY_SHORT[$g->weekday].' '.substr($g->starts_at, 0, 5))->join(' · ') }}@endif</td>
            <td><span class="tag tag--{{ $s->status }}">{{ $s->statusLabel() }}</span>@if ($sub && in_array($sub->status, ['past_due', 'paused'], true))<small><span class="tag tag--{{ $sub->status }} tag--xs">{{ $sub->statusLabel() }}</span></small>@elseif ($sub?->ends_on && $s->status !== 'cancelled')<small>Baja el {{ fmt_date($sub->ends_on) }}</small>@endif</td>
            <td class="num">@if ($sub && $s->status !== 'cancelled'){{ money($sub->amount_cents) }}<small>{{ $sub->weekly }}/sem · {{ config('school.period_labels')[$sub->period] ?? $sub->period }}</small>@else<span class="muted">—</span>@endif</td>
          </tr>
        @empty
          <tr><td colspan="6" class="muted">No hay alumnos con estos filtros.</td></tr>
        @endforelse
      </tbody>
    </table>
  </div>
  {{ $students->links('partials.pager') }}
</div>
@endsection
