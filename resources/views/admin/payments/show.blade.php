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
      <dt>Titular</dt><dd><a href="/admin/titulares/{{ $payment->user_id }}">{{ $payment->user->displayName() }}</a> · {{ $payment->user->email }}</dd>
      <dt>Creado</dt><dd>{{ fmt_date($payment->created_at, true) }}</dd>
      <dt>Pagado</dt><dd>{{ fmt_date($payment->paid_at, true) }}{{ $payment->method ? ' · '.$payment->method : '' }}</dd>
      <dt>Intentos</dt><dd>{{ $payment->attempts }}{{ $payment->last_attempt_at ? ' · último '.fmt_date($payment->last_attempt_at, true) : '' }}</dd>
      @if ($payment->failure_message)<dt>Error</dt><dd>{{ $payment->failure_message }}</dd>@endif
      @if ($payment->stripe_payment_intent)<dt>Stripe</dt><dd><code>{{ $payment->stripe_payment_intent }}</code></dd>@endif
    </dl>
  </section>
  <section class="card">
    <h2 class="h3">Acciones</h2>
    @if ($payment->isOpen())
      <div class="stack">
        <form method="post" action="/admin/pagos/{{ $payment->id }}/cobrar" data-confirm="¿Cobrar ahora con la tarjeta guardada ({{ $payment->user->cardLabel() }})?">@csrf<button class="btn btn--sm btn--block" type="submit">Cobrar con tarjeta guardada</button></form>
        <form method="post" action="/admin/pagos/{{ $payment->id }}/reenviar">@csrf<button class="btn btn--sm btn--ghost btn--block" type="submit">Enviar enlace de pago</button></form>
        <form method="post" action="/admin/pagos/{{ $payment->id }}/pagado" data-confirm="¿Marcar como cobrado fuera de Stripe?">
          @csrf
          <div class="row"><select name="method" style="flex:1"><option value="efectivo">Efectivo</option><option value="transferencia">Transferencia</option><option value="bizum">Bizum</option><option value="datáfono">Datáfono</option></select><button class="btn btn--sm btn--ghost" type="submit">Marcar pagado</button></div>
        </form>
        <form method="post" action="/admin/pagos/{{ $payment->id }}/anular" data-confirm="¿Anular este cobro?">@csrf<button class="link link--danger" type="submit">Anular cobro</button></form>
      </div>
      <p class="small muted mt-s">Enlace de pago: <code style="overflow-wrap:anywhere">{{ $payment->payUrl() }}</code></p>
    @elseif ($payment->status === 'paid')
      <form method="post" action="/admin/pagos/{{ $payment->id }}/devolver" data-confirm="¿Devolver {{ money($payment->amount_cents) }}? {{ $payment->stripe_payment_intent ? 'Se reembolsará en la tarjeta.' : '' }}">@csrf<button class="btn btn--sm btn--danger btn--ghost" type="submit">Devolver pago</button></form>
    @else
      <p class="muted">Sin acciones disponibles.</p>
    @endif
  </section>
</div>
@endsection
