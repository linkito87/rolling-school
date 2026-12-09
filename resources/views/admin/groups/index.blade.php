@extends('layouts.admin')

@section('content')
<div class="adm__head">
  <h1 class="h1">Clases</h1>
  <div class="actions">
    <form method="get" class="inline-form">
      <select name="modalidad" data-autosubmit>
        <option value="">Todas las modalidades</option>
        @foreach (config('school.modalities') as $k => $v)<option value="{{ $k }}" @selected(request('modalidad') === $k)>{{ $v }}</option>@endforeach
      </select>
    </form>
    <a class="btn btn--sm" href="/admin/clases/nueva">+ Nueva clase</a>
  </div>
</div>

@if ($groups->isEmpty())
  <div class="empty"><h2 class="h3">Aún no hay clases</h2><p class="muted">Crea las clases semanales (día, hora, modalidad y nivel) para poder asignar alumnos.</p><a class="btn mt-s" href="/admin/clases/nueva">Crear la primera clase</a></div>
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
              <small>{{ $g->active_students_count }}/{{ $g->capacity }} alumnos</small>
              <span class="capbar"><i class="{{ $pct >= 100 ? 'is-full' : '' }}" style="width: {{ $pct }}%"></i></span>
            </a>
          @endforeach
        </div>
      @endif
    @endforeach
  </div>
@endif
@endsection
