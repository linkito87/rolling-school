@extends('layouts.pwa')

@section('content')
<a class="back" href="/app/clases">← Mis clases</a>
<div class="pagehead">
  <p class="eyebrow">{{ $student->first_name }} · antes del {{ fmt_date($absence->recover_until) }}</p>
  <h1 class="h1">Recuperar clase</h1>
  <p class="muted">Clase avisada: {{ $absence->session->label() }}. Elige cualquier clase con plazas libres; puede ser de otro nivel.</p>
</div>

<div class="kidtabs" role="tablist">
  @foreach (config('school.modalities') as $key => $label)
    <a href="?m={{ $key }}" class="btn btn--sm {{ $modality === $key ? 'btn--dark' : 'btn--ghost' }}">{{ $label }}</a>
  @endforeach
</div>

<form method="post" action="/app/recuperar/{{ $absence->id }}" class="optlist">
  @csrf
  @php $month = null; @endphp
  @forelse ($options as $o)
    @php $m = fmt_month($o->date); @endphp
    @if ($m !== $month)
      @php $month = $m; @endphp
      <h3 class="month">{{ $m }}</h3>
    @endif
    <button class="opt" type="submit" name="session" value="{{ $o->id }}">
      @include('member._datebadge', ['date' => $o->date])
      <span class="next__main">
        <strong>{{ $o->group->time() }}</strong>
        <small>{{ $o->group->level?->name ?? 'Todos los niveles' }}{{ $o->group->level_id && $o->group->level_id === $student->level_id ? ' · tu nivel' : '' }}{{ $o->group->location ? ' · '.$o->group->location : '' }}</small>
      </span>
      <span class="tag {{ $o->freeSpots() <= 2 ? 'tag--pending' : 'tag--ok' }}">{{ $o->freeSpots() }} {{ $o->freeSpots() === 1 ? 'plaza' : 'plazas' }}</span>
    </button>
  @empty
    <div class="empty"><p>No hay clases con plazas libres en este periodo. Prueba con la otra modalidad o vuelve a mirar más adelante.</p></div>
  @endforelse
</form>
@endsection
