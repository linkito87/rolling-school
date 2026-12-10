@extends('layouts.pwa')

@php $self = $student->is_self; @endphp

@section('content')
<a class="back" href="/app/pagos">← Pagos</a>
<div class="pagehead">
  <h1 class="h1">{{ $self ? 'Darme de baja' : 'Dar de baja a '.$student->first_name }}</h1>
  @unless ($locked)<p>Sentimos que {{ $self ? 'lo dejes' : 'lo deje' }}. Antes de confirmar, esto es lo que pasa:</p>@endunless
</div>

@if ($locked)
  <div class="empty"><p class="mb-0">{{ $locked }}</p></div>
@else
  <div class="card">
    <ul class="facts">
      @if ($end)
        <li>@icon('calendar')<span>{{ $self ? 'Puedes' : $student->first_name.' puede' }} seguir viniendo a clase hasta el <strong>{{ fmt_date($end) }}</strong>, que es lo que ya está pagado.</span></li>
        <li>@icon('euro')<span><strong>No se cobra ninguna cuota más.</strong>@if ($sub->next_charge_on) La del {{ fmt_date($sub->next_charge_on) }} queda cancelada.@endif</span></li>
        <li>@icon('undo')<span>Si cambias de idea antes de ese día, puedes anular la baja desde Pagos.</span></li>
      @else
        <li>@icon('calendar')<span>La baja es <strong>desde hoy</strong>: ahora mismo no hay ningún periodo pagado.</span></li>
        <li>@icon('euro')<span><strong>No se cobra ninguna cuota más.</strong></span></li>
      @endif
      <li>@icon('users')<span>{{ $self ? 'Dejas' : 'Deja' }} libre {{ $self ? 'tu' : 'su' }} plaza en clase. Para volver más adelante habrá que ver si quedan plazas.</span></li>
    </ul>
  </div>

  <div class="howto">
    <strong>¿Es solo por un tiempo?</strong>
    <p>Por una lesión o unos meses fuera podemos dejar la cuota en pausa: no se cobra y {{ $self ? 'conservas tu' : 'conserva su' }} plaza. Escríbenos a <a class="link" href="mailto:{{ config('school.business.email') }}">{{ config('school.business.email') }}</a> y lo dejamos hecho.</p>
  </div>

  <form class="card mt" method="post" action="/app/baja/{{ $student->id }}"
        data-confirm-title="{{ $self ? '¿Confirmas tu baja?' : '¿Confirmas la baja de '.$student->first_name.'?' }}"
        data-confirm="{{ $end ? 'Último día de clase: '.fmt_date($end).'. No se cobrará ninguna cuota más.' : 'Es desde hoy y no se cobrará ninguna cuota más.' }} Te enviamos un email de confirmación y avisamos a la escuela."
        data-confirm-ok="Sí, dar de baja">
    @csrf
    <label class="field"><span>¿Por qué {{ $self ? 'lo dejas' : 'lo deja' }}?</span>
      <select name="reason" required>
        <option value="">Elige un motivo</option>
        @foreach ($reasons as $k => $v)<option value="{{ $k }}" @selected(old('reason') === $k)>{{ $v }}</option>@endforeach
      </select>
      <small>Nos ayuda a mejorar la escuela.</small>
    </label>
    <label class="field"><span>¿Quieres contarnos algo más? <small>opcional</small></span><textarea name="note" rows="2" maxlength="190">{{ old('note') }}</textarea></label>
    <button class="btn btn--danger btn--block" type="submit">@icon('ban')Tramitar la baja</button>
  </form>
  <p class="center"><a class="link" href="/app/pagos">No, {{ $self ? 'sigo' : 'sigue' }} en la escuela</a></p>
@endif
@endsection
