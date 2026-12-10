@extends('layouts.pwa')

@php
  $whose = $student->is_self ? 'tu cuota' : 'la cuota de '.$student->first_name;
  $each = ['mensual' => 'al mes', 'trimestral' => 'cada trimestre', 'anual' => 'al año'];
  $chosen = $sub?->next_period ?: $sub?->period;
  $monthly = $options['mensual']['regular'] ?? null;
@endphp

@section('content')
<a class="back" href="/app/pagos">← Pagos</a>
<div class="pagehead">
  <h1 class="h1">Forma de pago{{ $student->is_self ? '' : ' de '.$student->first_name }}</h1>
  @unless ($locked)<p>Elige cada cuánto quieres pagar {{ $whose }}. El cambio se aplica en la próxima renovación, el {{ fmt_date($sub->next_charge_on) }}; hasta entonces todo sigue igual.</p>@endunless
</div>

@if ($locked)
  <div class="empty"><p class="mb-0">{{ $locked }}</p></div>
@elseif (count($options) < 2)
  <div class="empty"><p class="mb-0">Ahora mismo solo hay una forma de pago para {{ $student->is_self ? 'tus clases' : 'sus clases' }}. Si necesitas otra, escríbenos.</p></div>
@else
  <form method="post" action="/app/pago/{{ $student->id }}">
    @csrf
    <div class="planopts" role="radiogroup" aria-label="Forma de pago">
      @foreach ($options as $period => $o)
        @php
          $current = $period === $sub->period;
          $perMonth = (int) round($o['regular'] / $o['months']);
          $saves = $monthly && $o['months'] > 1 ? $monthly * $o['months'] - $o['regular'] : 0;
        @endphp
        <label class="planopt">
          <input type="radio" name="period" value="{{ $period }}" @checked($period === $chosen)>
          <span class="planopt__main">
            <strong>{{ period_label($period) }}@if ($current) <em class="tag">La que tienes</em>@endif</strong>
            @if ($current)
              <small>Sigues como hasta ahora: {{ money($o['regular']) }} {{ $each[$period] ?? '' }}.</small>
            @elseif ($o['partial'])
              <small>El {{ fmt_day($o['on']) }} se cobran {{ money($o['first']) }} por {{ $o['partial'] === 1 ? fmt_month($o['start']) : 'los '.$o['partial'].' meses hasta '.fmt_month($o['end']) }}; después, {{ money($o['regular']) }} {{ $each[$period] ?? '' }}.</small>
            @else
              <small>El {{ fmt_day($o['on']) }} se cobran {{ money($o['regular']) }}{{ $o['months'] > 1 ? ', de '.MONTHS[$o['start']->month - 1].' a '.fmt_month($o['end']) : '' }}.</small>
            @endif
            @if ($saves > 0)<small class="planopt__save">Sale a {{ money($perMonth) }} al mes: {{ money($saves) }} menos que pagando mes a mes.</small>@endif
          </span>
          <span class="planopt__amt">{{ money($o['regular']) }}<small>{{ $each[$period] ?? '' }}</small></span>
        </label>
      @endforeach
    </div>
    @if ($sub->next_period)
      <p class="legal">Ya habías pedido pasar a pago {{ mb_strtolower(period_label($sub->next_period)) }}. Si eliges «{{ period_label($sub->period) }}», se anula ese cambio.</p>
    @endif
    <button class="btn btn--lg btn--block" type="submit">@icon('check')Guardar forma de pago</button>
    <p class="legal center">Ahora no se cobra nada. {{ $student->guardian?->hasCard() ? 'El día de la renovación se cobra en tu tarjeta '.$student->guardian->cardLabel().'.' : 'El día de la renovación la cuota queda pendiente para pagarla en la escuela o con tarjeta.' }} Puedes volver a cambiarlo antes de esa fecha.</p>
  </form>
@endif
@endsection
