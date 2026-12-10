@extends('layouts.pwa')

@section('content')
<div class="pagehead">
  <h1 class="h1">Pagos</h1>
  <p>Tus cuotas y los recibos de todo lo que has pagado.</p>
</div>

@php $subs = $students->filter(fn ($s) => $s->subscription && $s->status !== 'cancelled'); @endphp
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
            <small class="fees__when">{{ $sub->isPaused() ? 'En pausa hasta '.fmt_month($sub->paused_until ?? $sub->next_charge_on) : ($sub->next_charge_on ? 'Próximo cobro el '.fmt_date($sub->next_charge_on) : $sub->statusLabel()) }}</small>
          </div>
          <strong class="fees__amt">{{ money($sub->amount_cents) }}</strong>
        </li>
      @endforeach
    </ul>
    <p class="cardline">@icon('card')<span>Se cobra el día {{ config('school.billing_day') }} en tu tarjeta {{ auth()->user()->cardLabel() }}. <a class="link" href="/app/perfil#tarjeta">Cambiar tarjeta</a></span></p>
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
