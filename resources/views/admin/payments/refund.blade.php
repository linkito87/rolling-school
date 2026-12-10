@extends('layouts.admin')

@section('content')
<a class="back" href="/admin/pagos/{{ $payment->id }}">← Pago {{ $payment->number }}</a>
<div class="adm__head"><h1 class="h1">Devolver pago</h1></div>

<div class="adm__grid">
  <form method="post" action="/admin/pagos/{{ $payment->id }}/devolver" class="card" data-confirm-title="¿Confirmas la devolución?" data-confirm="No se puede deshacer." data-confirm-ok="Devolver">
    @csrf
    <dl class="dl" style="margin-bottom:16px">
      <dt>Cuenta</dt><dd>{{ $payment->user->displayName() }} · {{ $payment->user->email }}</dd>
      <dt>Recibo</dt><dd>{{ $payment->number }} · {{ money($payment->amount_cents) }} · {{ $payment->method }}</dd>
      @if ($payment->refunded_cents)<dt>Ya devuelto</dt><dd>{{ money($payment->refunded_cents) }}</dd>@endif
      <dt>Se devuelve</dt><dd>{{ in_array($payment->method, \App\Services\Billing::MANUAL_METHODS, true) || ! $payment->stripe_payment_intent ? 'A mano (se cobró fuera de Stripe): solo queda registrado.' : 'En la tarjeta, a través de Stripe.' }}</dd>
    </dl>
    <label class="field"><span>Importe a devolver (€)</span>
      <span class="money-in"><input type="text" inputmode="decimal" name="amount" value="{{ old('amount', number_format($payment->refundable() / 100, 2, ',', '')) }}" required><i>€</i></span>
      <small class="cfg__help">Como mucho {{ money($payment->refundable()) }}.</small></label>
    <label class="field"><span>Motivo</span><textarea name="reason" rows="3" required minlength="4" maxlength="250" placeholder="p. ej. Baja por lesión: se devuelve la parte de febrero">{{ old('reason') }}</textarea>
      <small class="cfg__help">Se envía en el email de la devolución y queda en el registro.</small></label>
    <button class="btn btn--danger" type="submit">@icon('undo') Devolver</button>
  </form>
  <aside class="card">
    <h2 class="h3">Qué pasa al devolver</h2>
    <p class="small">La cuenta recibe un email con el importe y el motivo. Si se pagó con tarjeta, Stripe además le envía su justificante y el dinero llega en 5 a 10 días.</p>
    <p class="small">La devolución queda en Actividad con tu nombre.</p>
  </aside>
</div>
@endsection
