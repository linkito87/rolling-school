@extends('layouts.pwa')

@section('content')
<div class="pagehead">
  <h1 class="h1">Pagos</h1>
  <p>Tus cuotas y los recibos de todo lo que has pagado.</p>
</div>

@php
$subs = $students->filter(fn ($s) => $s->subscription && $s->status !== 'cancelled');
// Un código vale para quien tiene la cuota en marcha y no ha tramitado la baja.
$forCode = $subs->filter(fn ($s) => ! $s->subscription->ends_on && in_array($s->subscription->status, ['active', 'paused'], true))->values();
@endphp
@if ($subs->isNotEmpty())
  <div class="card">
    <h2 class="h3">{{ $subs->count() > 1 ? 'Vuestras cuotas' : 'Tu cuota' }}</h2>
    <ul class="fees">
      @foreach ($students as $s)
        @continue(! $subs->contains($s))
        @php $sub = $s->subscription; @endphp
        <li class="{{ wheel_class($loop->index) }}">
          <span class="wheel wheel--sm" aria-hidden="true">{{ initials($s->fullName()) }}</span>
          <div class="fees__main">
            <strong>{{ $s->first_name }}</strong>
            <small>{{ $sub->weekly }} {{ $sub->weekly == 1 ? 'clase' : 'clases' }} a la semana, {{ mb_strtolower(period_label($sub->period)) }}</small>
            @if ($sub->discount_id && $sub->discount)<small>Con el descuento {{ $sub->discount->label() }}</small>@endif
            @if ($sub->discount_id && $sub->discount?->isOnce())<small>Solo en el próximo cobro</small>@endif
            <small class="fees__when">{{ $sub->ends_on ? 'Baja el '.fmt_date($sub->ends_on).': no se cobra más' : ($sub->isPaused() ? 'En pausa hasta '.fmt_month($sub->paused_until ?? $sub->next_charge_on) : ($sub->next_charge_on ? 'Próximo cobro el '.fmt_date($sub->next_charge_on) : $sub->statusLabel())) }}</small>
            @if ($sub->next_period && ! $sub->ends_on)<small class="fees__when">Desde ese día, pago {{ mb_strtolower(period_label($sub->next_period)) }}</small>@endif
            <div class="fees__acts">
              @if ($sub->ends_on)
                <form method="post" action="/app/baja/{{ $s->id }}/anular" data-confirm-title="¿Anular la baja{{ $s->is_self ? '' : ' de '.$s->first_name }}?" data-confirm="{{ $s->is_self ? 'Sigues' : 'Sigue' }} en la escuela y la cuota se vuelve a cobrar en su día. Avisamos a la escuela." data-confirm-ok="Anular la baja" data-confirm-tone="neutral">@csrf<button class="link" type="submit">Anular la baja</button></form>
              @elseif (in_array($sub->status, ['active', 'paused'], true))
                <a class="link" href="/app/pago/{{ $s->id }}">Cambiar forma de pago</a>
                <a class="link link--quiet" href="/app/baja/{{ $s->id }}">{{ $s->is_self ? 'Darme de baja' : 'Dar de baja' }}</a>
              @endif
            </div>
          </div>
          <strong class="fees__amt">{{ money($sub->amount_cents) }}</strong>
        </li>
      @endforeach
    </ul>
    @if (auth()->user()->hasCard())
      <p class="cardline">@icon('card')<span>Se cobra el día {{ config('school.billing_day') }} en tu tarjeta {{ auth()->user()->cardLabel() }}. <a class="link" href="/app/perfil#tarjeta">Cambiar tarjeta</a></span></p>
    @elseif ($needsCard)
      <p class="cardline">@icon('card')<span>No tienes tarjeta guardada. Con ella las cuotas se cobran solas el día {{ config('school.billing_day') }}, y al guardarla no se cobra nada. <a class="link" href="/app/perfil#tarjeta">Añadir tarjeta</a></span></p>
    @endif
    @if ($forCode->isNotEmpty())
      <details class="codebox" @if (old('code')) open @endif>
        <summary>@icon('percent')<span>¿Tienes un código de descuento?</span></summary>
        <form method="post" action="/app/descuento">
          @csrf
          @if ($forCode->count() > 1)
            <label class="field"><span>Para quién es</span>
              <select name="student" required>
                @foreach ($forCode as $s)<option value="{{ $s->id }}" @selected((int) old('student') === $s->id)>{{ $s->first_name }}</option>@endforeach
              </select>
            </label>
          @else
            <input type="hidden" name="student" value="{{ $forCode->first()->id }}">
          @endif
          <label class="field"><span>Código</span>
            <input class="codebox__in" type="text" name="code" value="{{ old('code') }}" required maxlength="40" autocomplete="off" autocapitalize="characters" spellcheck="false">
          </label>
          <button class="btn btn--block" type="submit">@icon('check')Aplicar el código</button>
          <p class="legal">Vale desde {{ $forCode->count() > 1 ? 'su' : 'la' }} próxima cuota. Ahora no se cobra nada.</p>
        </form>
      </details>
    @endif
  </div>
@endif

@if ($payments->isNotEmpty())<h2 class="sectitle">Recibos</h2>@endif
<div class="paylist">
  @forelse ($payments as $p)
    <div class="payrow">
      <div class="payrow__main">
        <strong>{{ money($p->amount_cents) }}</strong>
        @foreach ($p->items as $it)<small>{{ $it->description }}</small>@endforeach
        <small class="payrow__when">{{ fmt_date($p->paid_at ?? $p->created_at) }}{{ $p->number ? ' · '.$p->number : '' }}</small>
      </div>
      @if ($p->status === 'paid')
        <a class="btn btn--ghost btn--sm" href="/app/recibo/{{ $p->id }}">@icon('download')Recibo</a>
      @elseif ($p->isOpen())
        <a class="btn btn--sm" href="{{ $p->payUrl() }}">@icon('euro')Pagar</a>
      @else
        <span class="tag tag--{{ $p->status }}">{{ $p->statusLabel() }}</span>
      @endif
    </div>
  @empty
    <div class="empty"><p class="muted mb-0">Todavía no hay pagos. Cuando haya alguno, aquí tendrás su recibo.</p></div>
  @endforelse
</div>
@endsection
