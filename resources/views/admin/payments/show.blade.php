@extends('layouts.admin')

@section('content')
<a class="back" href="/admin/pagos">← Pagos</a>
<div class="adm__head">
  <div><p class="eyebrow">{{ \App\Models\Payment::KINDS[$payment->kind] ?? 'Pago' }} · {{ $payment->user->displayName() }}</p><h1 class="h1">{{ money($payment->amount_cents) }} <span class="tag tag--{{ $payment->status }}">{{ $payment->statusLabel() }}</span></h1></div>
  @if ($payment->number)<a class="btn btn--sm btn--ghost" href="/admin/pagos/{{ $payment->id }}/recibo" target="_blank">@icon('download') Recibo {{ $payment->number }}</a>@endif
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
      @if ($payment->paid_at)<dt>Pagado</dt><dd>{{ fmt_date($payment->paid_at, true) }} · {{ $payment->method ?: 'tarjeta' }}</dd>@endif
      @if ($payment->attempts)<dt>Intentos con tarjeta</dt><dd>{{ $payment->attempts }}{{ $payment->last_attempt_at ? ' · último '.fmt_date($payment->last_attempt_at, true) : '' }}</dd>@endif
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
          <form method="post" action="/admin/pagos/{{ $payment->id }}/cobrar" data-confirm="¿Cobrar {{ money($payment->amount_cents) }} con la tarjeta {{ $payment->user->cardLabel() }}?" data-confirm-ok="Cobrar" data-confirm-tone="neutral">@csrf<button class="btn btn--block" type="submit">@icon('euro') Cobrar con tarjeta ({{ $payment->user->cardLabel() }})</button></form>
        @endif
        <button type="button" class="btn btn--ghost btn--block" data-cash="/admin/pagos/{{ $payment->id }}/pagado" data-cash-amount="{{ money($payment->amount_cents) }}" data-cash-email="{{ $payment->user->email }}">@icon('euro') Registrar pago en mano</button>
        <form method="post" action="/admin/pagos/{{ $payment->id }}/reenviar" data-confirm-title="¿Enviar el enlace de pago?" data-confirm="Le llegará a {{ $payment->user->email }} un email con el botón para pagar {{ money($payment->amount_cents) }} con tarjeta." data-confirm-ok="Enviar email" data-confirm-tone="neutral">@csrf<button class="btn btn--ghost btn--block" type="submit">@icon('mail') Enviar enlace de pago por email</button></form>
        <button type="button" class="btn btn--ghost btn--block" data-copy="{{ $payment->payUrl() }}">@icon('copy') Copiar enlace de pago</button>
        @if ($payment->status === 'failed')
          <form method="post" action="/admin/pagos/{{ $payment->id }}/pendiente" data-confirm-title="¿Dejar pendiente de pago?" data-confirm="Dejará de reintentarse con la tarjeta." data-confirm-ok="Dejar pendiente" data-confirm-tone="neutral">@csrf<button class="btn btn--ghost btn--block" type="submit">@icon('clock') Dejar pendiente de pago</button></form>
        @endif
        <form method="post" action="/admin/pagos/{{ $payment->id }}/anular" data-confirm-title="¿Anular este cobro?" data-confirm="No se cobrará. Si te equivocas, puedes reabrirlo desde la Papelera." data-confirm-ok="Anular cobro">@csrf<button class="link link--danger" type="submit">Anular cobro</button></form>
      </div>
      <p class="small muted mt-s">«En mano» es efectivo, Bizum, transferencia o datáfono: indicas el día y si se envía el recibo.</p>
    @elseif ($payment->refundable() > 0)
      <a class="btn btn--danger" href="/admin/pagos/{{ $payment->id }}/devolver">@icon('undo') Devolver…</a>
      <p class="small muted mt-s">Puedes devolver todo o una parte. Te pediremos confirmar tu identidad.</p>
    @else
      <p class="muted">Sin acciones disponibles.</p>
    @endif
  </section>
</div>
@include('admin.payments._cash')
@endsection
