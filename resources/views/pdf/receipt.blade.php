<!doctype html>
<html lang="es"><head><meta charset="utf-8"><title>Recibo {{ $payment->number }}</title>
<style>
  @page { margin: 36px 42px; }
  body { font-family: DejaVu Sans, Arial, sans-serif; color: #292828; font-size: 12px; }
  .head { background: #0A0000; color: #fff; padding: 18px 22px; border-radius: 10px; }
  .head h1 { margin: 0; font-size: 22px; letter-spacing: 2px; text-transform: uppercase; }
  .head span { color: #F2A900; }
  .meta { width: 100%; margin: 22px 0; }
  .meta td { vertical-align: top; width: 50%; }
  .label { color: #6b6258; font-size: 10px; text-transform: uppercase; letter-spacing: 1px; }
  table.items { width: 100%; border-collapse: collapse; margin-top: 8px; }
  .items th { text-align: left; border-bottom: 2px solid #0A0000; padding: 6px 4px; font-size: 10px; text-transform: uppercase; letter-spacing: 1px; color: #6b6258; }
  .items td { padding: 8px 4px; border-bottom: 1px solid #E6D8C0; }
  .num { text-align: right; }
  .total td { font-weight: bold; font-size: 14px; border-bottom: 0; border-top: 2px solid #0A0000; }
  .stamp { display: inline-block; margin-top: 18px; border: 2px solid #1B7A3E; color: #1B7A3E; padding: 6px 14px; border-radius: 6px; font-weight: bold; text-transform: uppercase; letter-spacing: 2px; }
  .foot { position: fixed; bottom: 0; left: 0; right: 0; color: #6b6258; font-size: 10px; text-align: center; }
</style></head>
<body>
  <div class="head"><h1>Rolling <span>School</span></h1></div>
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
      <div class="label" style="margin-top:10px">Titular</div>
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
  <div class="foot">{{ $biz['legal_name'] }} · {{ $biz['website'] }}</div>
</body></html>
