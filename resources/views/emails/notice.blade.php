@extends('emails.layout')

@section('content')
@foreach ($lines as $line)
<p style="margin:0 0 14px;">{{ $line }}</p>
@endforeach
@if ($url && $cta)
<p style="margin:22px 0 8px;"><a href="{{ $url }}" style="display:inline-block;background:#F2A900;color:#0A0000;border:2px solid #0A0000;border-radius:27px;padding:12px 26px;font-weight:bold;text-decoration:none;text-transform:uppercase;letter-spacing:1px;">{{ $cta }}</a></p>
<p style="margin:0;color:#6b6258;font-size:13px;">Si el botón no funciona, copia este enlace: {{ $url }}</p>
@endif
@endsection
