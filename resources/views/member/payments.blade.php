@extends('layouts.pwa')

@section('content')
<div class="pagehead">
  <h1 class="h1">Pagos y recibos</h1>
</div>

@php $subs = $students->filter(fn ($s) => $s->subscription && $s->status !== 'cancelled'); @endphp
@if ($subs->isNotEmpty())
  <div class="card">
    <h2 class="h3">Tus cuotas</h2>
    <ul class="keylist mb-0">
      @foreach ($subs as $s)
        <li>
          <div><strong>{{ $s->first_name }}</strong><small>{{ modality_label($s->modality) }} · {{ $s->subscription->planLabel() }}@if ($s->subscription->discount_id && $s->subscription->discount) · {{ $s->subscription->discount->label() }}@endif</small></div>
          <div style="text-align:right"><strong>{{ money($s->subscription->amount_cents) }}</strong><small>{{ $s->subscription->isPaused() ? 'En pausa hasta '.fmt_month($s->subscription->paused_until ?? $s->subscription->next_charge_on) : ($s->subscription->next_charge_on ? 'Próximo: '.fmt_date($s->subscription->next_charge_on) : $s->subscription->statusLabel()) }}</small></div>
        </li>
      @endforeach
    </ul>
    <p class="small muted">Se cobra el día {{ config('school.billing_day') }} con tu tarjeta {{ auth()->user()->cardLabel() }}. <a href="/app/perfil#tarjeta">Cambiar tarjeta</a></p>
  </div>
@endif

<div class="paylist">
  @forelse ($payments as $p)
    <div class="payrow">
      <div class="payrow__main">
        <strong>{{ money($p->amount_cents) }}</strong>
        <small>{{ $p->summary() }}</small>
        <small>{{ fmt_date($p->paid_at ?? $p->created_at) }}{{ $p->number ? ' · '.$p->number : '' }}</small>
      </div>
      @if ($p->status === 'paid')
        <a class="btn btn--ghost btn--sm" href="/app/recibo/{{ $p->id }}">Recibo</a>
      @elseif ($p->isOpen())
        <a class="btn btn--sm" href="{{ $p->payUrl() }}">Pagar</a>
      @else
        <span class="tag tag--{{ $p->status }}">{{ $p->statusLabel() }}</span>
      @endif
    </div>
  @empty
    <div class="empty"><p class="muted">Todavía no hay pagos.</p></div>
  @endforelse
</div>
@endsection
