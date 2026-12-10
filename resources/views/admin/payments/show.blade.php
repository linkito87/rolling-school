@extends('layouts.admin')

@section('content')
<a class="back" href="/admin/pagos">← Pagos</a>
<div class="adm__head">
  <div><h1 class="h1">{{ money($payment->amount_cents) }}</h1><span class="tag tag--{{ $payment->status }}">{{ $payment->statusLabel() }}</span> <span class="tag">{{ \App\Models\Payment::KINDS[$payment->kind] ?? $payment->kind }}</span></div>
  @if ($payment->number)<a class="btn btn--sm btn--ghost" href="/admin/pagos/{{ $payment->id }}/recibo" target="_blank">Recibo {{ $payment->number }}</a>@endif
</div>

<div class="adm__grid">
  <section class="card">
    <div class="receipt mt-s">
      @foreach ($payment->items as $item)
        <div><span>{{ $item->description }}@if ($item->student) · <a href="/admin/alumnos/{{ $item->student_id }}">ficha</a>@endif</span><span>{{ money($item->amount_cents) }}</span></div>
      @endforeach
      <div class="receipt__total"><span>Total</span><span>{{ money($payment->amount_cents) }}</span></div>
    </div>
    <dl class="dl">
      <dt>Cuenta</dt><dd><a href="/admin/titulares/{{ $payment->user_id }}">{{ $payment->user->displayName() }}</a> · {{ $payment->user->email }}</dd>
      <dt>Creado</dt><dd>{{ fmt_date($payment->created_at, true) }}</dd>
      <dt>Pagado</dt><dd>{{ fmt_date($payment->paid_at, true) }}{{ $payment->method ? ' · '.$payment->method : '' }}</dd>
      <dt>Intentos</dt><dd>{{ $payment->attempts }}{{ $payment->last_attempt_at ? ' · último '.fmt_date($payment->last_attempt_at, true) : '' }}</dd>
      @if ($payment->collector)<dt>Cobrado por</dt><dd>{{ $payment->collector->displayName() }}</dd>@endif
      @if ($payment->refunded_cents)<dt>Devuelto</dt><dd>{{ money($payment->refunded_cents) }} · {{ fmt_date($payment->refunded_at, true) }}{{ $payment->refunder ? ' · '.$payment->refunder->displayName() : '' }}<small class="muted" style="display:block">{{ $payment->refund_reason }}</small></dd>@endif
      @if ($payment->failure_message && $payment->isOpen())<dt>Error</dt><dd>{{ $payment->failure_message }}</dd>@endif
      @if ($payment->stripe_payment_intent)<dt>Stripe</dt><dd><code>{{ $payment->stripe_payment_intent }}</code></dd>@endif
    </dl>
  </section>
  <section class="card">
    <h2 class="h3">Acciones</h2>
    @if ($payment->isOpen())
      <div class="stack">
        @if ($payment->user->hasCard())
          <form method="post" action="/admin/pagos/{{ $payment->id }}/cobrar" data-confirm="¿Cobrar {{ money($payment->amount_cents) }} con la tarjeta {{ $payment->user->cardLabel() }}?" data-confirm-ok="Cobrar" data-confirm-tone="neutral">@csrf<button class="btn btn--block" type="submit">Cobrar con tarjeta ({{ $payment->user->cardLabel() }})</button></form>
        @endif
        <form method="post" action="/admin/pagos/{{ $payment->id }}/pagado" class="paycash" data-confirm="¿Confirmas que has cobrado {{ money($payment->amount_cents) }} en mano?" data-confirm-ok="Sí, cobrado" data-confirm-tone="neutral">
          @csrf
          <label class="field"><span>Cobrar en mano</span>
            <select name="method">@foreach (\App\Services\Billing::MANUAL_METHODS as $m)<option value="{{ $m }}">{{ ucfirst($m) }}</option>@endforeach</select></label>
          <button class="btn btn--ghost btn--block" type="submit">Marcar como cobrado</button>
        </form>
        <form method="post" action="/admin/pagos/{{ $payment->id }}/reenviar">@csrf<button class="btn btn--ghost btn--block" type="submit">Enviar enlace de pago por email</button></form>
        @if ($payment->status === 'failed')
          <form method="post" action="/admin/pagos/{{ $payment->id }}/pendiente" data-confirm-title="¿Dejar pendiente de pago?" data-confirm="Dejará de reintentarse con la tarjeta." data-confirm-ok="Dejar pendiente" data-confirm-tone="neutral">@csrf<button class="btn btn--ghost btn--block" type="submit">Dejar pendiente de pago</button></form>
        @endif
        <form method="post" action="/admin/pagos/{{ $payment->id }}/anular" data-confirm-title="¿Anular este cobro?" data-confirm="No se cobrará." data-confirm-ok="Anular cobro">@csrf<button class="link link--danger" type="submit">Anular cobro</button></form>
      </div>
      <p class="small muted mt-s">Enlace de pago: <code style="overflow-wrap:anywhere">{{ $payment->payUrl() }}</code></p>
    @elseif ($payment->refundable() > 0)
      <a class="btn btn--danger" href="/admin/pagos/{{ $payment->id }}/devolver">Devolver…</a>
      <p class="small muted mt-s">Puedes devolver todo o una parte. Te pediremos confirmar tu identidad.</p>
    @else
      <p class="muted">Sin acciones disponibles.</p>
    @endif
  </section>
</div>
@endsection
