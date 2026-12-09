@extends('emails.layout')

@section('content')
<p style="margin:0 0 16px;">Usa este código para entrar en tu cuenta:</p>
<p style="margin:0 0 16px;font-size:38px;font-weight:bold;letter-spacing:10px;color:#0A0000;background:#FDEFDA;border-radius:12px;padding:16px;text-align:center;">{{ $code }}</p>
<p style="margin:0;color:#6b6258;font-size:14px;">Caduca en 10 minutos. Si no lo has pedido tú, puedes ignorar este mensaje.</p>
@endsection
