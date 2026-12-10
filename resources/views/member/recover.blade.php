@extends('layouts.pwa')

@section('content')
<a class="back" href="/app/clases">← Clases</a>
<div class="pagehead">
  <h1 class="h1">Recuperar una clase</h1>
  <p>En lugar de la clase del {{ mb_strtolower(DAY_NAMES[$absence->session->date->dayOfWeekIso]) }} {{ fmt_day($absence->session->date) }}{{ $student->is_self ? '' : ' de '.$student->first_name }}. Elige cualquier clase con plazas antes del {{ fmt_date($absence->recover_until) }}; puede ser de otro nivel.</p>
</div>

<div class="kidtabs">
  @foreach (config('school.modalities') as $key => $label)
    <a href="?m={{ $key }}" {!! $modality === $key ? 'aria-current="true"' : '' !!}>{{ $label }}</a>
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
    <button class="opt" type="submit" name="slot" value="{{ $o->class_group_id }}|{{ $o->date->toDateString() }}">
      @include('member._datebadge', ['date' => $o->date])
      <span class="next__main">
        <strong>{{ $o->group->time() }}</strong>
        <small>{{ $o->group->level?->name ?? 'Todos los niveles' }}{{ $o->group->level_id && $o->group->level_id === $student->level_id ? ($student->is_self ? ', tu nivel' : ', su nivel') : '' }}</small>
        @if ($o->group->location)<small>{{ $o->group->location }}</small>@endif
      </span>
      <span class="tag {{ $o->freeSpots() <= 2 ? 'tag--pending' : 'tag--ok' }}">{{ $o->freeSpots() }} {{ $o->freeSpots() === 1 ? 'plaza' : 'plazas' }}</span>
    </button>
  @empty
    <div class="empty"><p>No hay clases con plazas libres en este periodo. Prueba con la otra modalidad o vuelve a mirar más adelante.</p></div>
  @endforelse
</form>
@endsection
