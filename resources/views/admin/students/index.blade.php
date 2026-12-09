@extends('layouts.admin')

@section('content')
<div class="adm__head">
  <h1 class="h1">Alumnos</h1>
  <a class="btn btn--sm" href="/admin/alumnos/nuevo">+ Nuevo alumno</a>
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
  <button class="btn btn--sm btn--dark" type="submit">Buscar</button>
</form>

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
