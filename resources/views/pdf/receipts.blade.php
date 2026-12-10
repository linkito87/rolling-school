<!doctype html>
<html lang="es"><head><meta charset="utf-8"><title>Recibos · {{ $label }}</title>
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
  .page { page-break-after: always; }
  .page:last-child { page-break-after: auto; }
</style></head>
<body>
  @foreach ($payments as $payment)
    <div class="page">
      @include('pdf._receipt', ['payment' => $payment])
    </div>
  @endforeach
  <div class="foot">{{ $biz['legal_name'] }} · {{ $biz['website'] }}</div>
</body></html>
