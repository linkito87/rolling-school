{{-- Una clase de la lista de «Clases»: fija, recuperación o prueba, con lo que se puede hacer con ella. --}}
@php
  $off = $x['kind'] === 'regular' && ($x['absence'] || $x['session']?->cancelled);
  // Sin crear el registro del día: solo existe cuando pasa algo en esa clase.
  $changeable = $agendaSvc->isChangeableAt($x['group'], $x['date']);
@endphp
<div class="sess {{ $off ? 'is-off' : '' }}">
  @include('member._datebadge', ['date' => $x['date']])
  <div class="next__main">
    <strong>{{ $x['group']->time() }}</strong>
    {{-- En sus clases fijas basta el sitio; en una recuperación o una prueba se dice además de qué clase se trata. --}}
    @if ($x['kind'] !== 'regular' || ! $x['group']->location)<small>{{ modality_label($x['group']->modality) }}, {{ mb_strtolower($x['group']->level?->name ?? 'Todos los niveles') }}</small>@endif
    @if ($x['group']->location)<small>{{ $x['group']->location }}</small>@endif
    @if ($x['session']?->cancelled && $x['session']->cancel_reason)<small class="sess__why">{{ $x['session']->holiday_id ? $x['session']->cancel_reason : 'Motivo: '.$x['session']->cancel_reason }}</small>@endif
  </div>
  <div class="sess__actions">
    @if ($x['session']?->cancelled)
      <span class="tag tag--ko">{{ $x['session']->holiday_id ? 'Festivo' : 'Sin clase' }}</span>
    @elseif ($x['kind'] === 'trial')
      <span class="tag tag--trial">Prueba</span>
    @elseif ($x['kind'] === 'recovery')
      <span class="tag tag--recovery">Recuperación</span>
      @if ($changeable)
        <form method="post" action="/app/recuperar/{{ $x['absence']->id }}/anular" data-confirm-title="¿Anular esta recuperación?" data-confirm="Podrás elegir otra clase para recuperar." data-confirm-ok="Anular recuperación">@csrf<button class="link small" type="submit">Anular</button></form>
      @endif
    @elseif ($x['absence'])
      <span class="tag">Avisado</span>
      @if ($changeable && ! $x['absence']->recovery_session_id)
        <form method="post" action="/app/ausencias/{{ $x['absence']->id }}/deshacer">@csrf<button class="link small" type="submit">Sí que iré</button></form>
      @endif
    @elseif ($changeable && $a['used'] < $limit)
      <form method="post" action="/app/clases/{{ $s->id }}/cancelar" data-confirm-title="{{ $s->is_self ? '¿No irás' : '¿'.$s->first_name.' no irá' }} el {{ mb_strtolower(DAY_NAMES[$x['date']->dayOfWeekIso]) }} {{ fmt_day($x['date']) }}?" data-confirm="{{ $s->is_self ? 'Podrás' : 'Podrá' }} recuperarla en otra clase con plazas durante un mes. No se envía ningún email." data-confirm-ok="Sí, avisar" data-confirm-tone="neutral">
        @csrf
        <input type="hidden" name="group" value="{{ $x['group']->id }}">
        <input type="hidden" name="date" value="{{ $x['date']->toDateString() }}">
        <button class="btn btn--ghost btn--sm" type="submit">No puedo ir</button>
      </form>
    @endif
  </div>
</div>
