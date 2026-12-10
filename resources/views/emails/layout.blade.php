@php $biz = config('school.business'); @endphp
<!doctype html>
<html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width"><title>{{ $title }}</title></head>
<body style="margin:0;background:#FDEFDA;font-family:'Helvetica Neue',Arial,sans-serif;color:#292828;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#FDEFDA;padding:24px 12px;"><tr><td align="center">
  <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:520px;">
    <tr><td align="center" style="background:#0A0000;border-radius:16px 16px 0 0;padding:14px 28px;">
      <img src="{{ rtrim(config('app.url'), '/') }}/assets/logo-school-mail.png" width="152" height="108" alt="Rolling School" style="display:block;margin:0 auto;border:0;width:152px;height:108px;color:#ffffff;font-size:18px;font-weight:bold;">
    </td></tr>
    <tr><td style="background:#ffffff;border-radius:0 0 16px 16px;padding:28px;font-size:16px;line-height:1.5;">
      <h1 style="margin:0 0 12px;font-size:24px;line-height:1.2;color:#0A0000;">{{ $title }}</h1>
      @yield('content')
    </td></tr>
    <tr><td style="padding:18px 28px;font-size:12px;line-height:1.5;color:#6b6258;text-align:center;">
      {{ $biz['legal_name'] ?? '' }} · {{ $biz['address'] ?? '' }}<br>
      {{ $biz['phone'] ?? '' }} · {{ $biz['email'] ?? '' }}
    </td></tr>
  </table>
</td></tr></table>
</body></html>
