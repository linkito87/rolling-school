  <div class="head"><img src="{{ public_path('assets/logo-school-mail.png') }}" width="124" height="88" alt="Rolling School"></div>
  <table class="meta"><tr>
    <td>
      <div class="label">Emisor</div>
      <strong>{{ $biz['legal_name'] }}</strong><br>
      @if ($biz['tax_id']) NIF {{ $biz['tax_id'] }}<br>@endif
      {{ $biz['address'] }}<br>{{ $biz['email'] }} · {{ $biz['phone'] }}
    </td>
    <td>
      <div class="label">Recibo</div>
      <strong style="font-size:16px">{{ $payment->number }}</strong><br>
      Fecha: {{ fmt_date($payment->paid_at) }}<br>
      Forma de pago: {{ $payment->method ?: 'tarjeta' }}
      <div class="label" style="margin-top:10px">Cliente</div>
      <strong>{{ $payment->user->name }}</strong><br>
      @if ($payment->user->tax_id) {{ $payment->user->tax_id }}<br>@endif
      @if ($payment->user->address) {{ $payment->user->address }}<br>@endif
      {{ $payment->user->email }}
    </td>
  </tr></table>

  <table class="items">
    <thead><tr><th>Concepto</th><th>Alumno</th><th>Periodo</th><th class="num">Importe</th></tr></thead>
    <tbody>
      @foreach ($payment->items as $item)
        <tr>
          <td>{{ $item->description }}</td>
          <td>{{ $item->student?->fullName() }}</td>
          <td>{{ $item->period_start ? fmt_date($item->period_start).' – '.fmt_date($item->period_end) : '' }}</td>
          <td class="num">{{ money($item->amount_cents) }}</td>
        </tr>
      @endforeach
      <tr class="total"><td colspan="3">Total</td><td class="num">{{ money($payment->amount_cents) }}</td></tr>
      @if ($payment->refunded_cents)
        <tr><td colspan="3">Devuelto el {{ fmt_date($payment->refunded_at) }}{{ $payment->refund_reason ? ' · '.$payment->refund_reason : '' }}</td><td class="num">−{{ money($payment->refunded_cents) }}</td></tr>
        <tr class="total"><td colspan="3">Importe neto</td><td class="num">{{ money($payment->amount_cents - $payment->refunded_cents) }}</td></tr>
      @endif
    </tbody>
  </table>
  <div class="stamp">Pagado</div>
  <p style="color:#6b6258;margin-top:14px">Servicios de enseñanza deportiva. Importes con impuestos incluidos.</p>
