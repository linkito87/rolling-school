@extends('layouts.admin')

@php use App\Support\Settings; @endphp

@section('content')
<div class="adm__head"><h1 class="h1">Configuración</h1></div>

<nav class="cfgtabs" aria-label="Secciones de configuración">
  @foreach (Settings::GROUPS as $g => $label)
    <a href="/admin/configuracion?tab={{ $g }}" {!! $tab === $g ? 'aria-current="page"' : '' !!}>{{ $label }}</a>
  @endforeach
</nav>

<section class="card cfg">
  <form method="post" action="/admin/configuracion/{{ $tab }}" class="cfg__form" autocomplete="off">
    @csrf
    @foreach (Settings::FIELDS as $key => [$g, $label, $path, $type, $help])
      @continue($g !== $tab)
      @php $f = str_replace('.', '__', $key); $val = old($f, Settings::formValue($key)); @endphp
      @if ($type === 'bool')
        <label class="check cfg__bool">
          <input type="hidden" name="{{ $f }}" value="0">
          <input type="checkbox" name="{{ $f }}" value="1" @checked($val)>
          <span><strong>{{ $label }}</strong>@if ($help)<small class="muted">{{ $help }}</small>@endif</span>
        </label>
      @else
        <label class="field">
          <span>{{ $label }}</span>
          @if (str_starts_with($type, 'select:'))
            <select name="{{ $f }}">
              @foreach (explode('|', substr($type, 7)) as $opt)
                <option value="{{ $opt }}" @selected((string) $val === $opt)>{{ $opt === '' ? '(ninguno)' : $opt }}</option>
              @endforeach
            </select>
          @elseif ($type === 'secret' || $type === 'password_hash')
            <input type="password" name="{{ $f }}" value="" autocomplete="new-password" placeholder="{{ Settings::hasSecret($key) ? '•••••••• guardada · escribe para cambiarla' : 'Sin configurar' }}">
            @if ($type === 'secret' && Settings::hasSecret($key))
              <span class="check cfg__clear"><input type="checkbox" name="{{ $f }}__clear" value="1" id="{{ $f }}__clear"> <label for="{{ $f }}__clear">Borrar la guardada</label></span>
            @endif
          @elseif ($type === 'money')
            <input type="text" inputmode="decimal" name="{{ $f }}" value="{{ $val }}" placeholder="0,00">
          @elseif ($type === 'int')
            <input type="number" name="{{ $f }}" value="{{ $val }}" min="0">
          @elseif ($type === 'list')
            <textarea name="{{ $f }}" rows="2">{{ $val }}</textarea>
          @else
            <input type="{{ $type === 'email' ? 'email' : ($type === 'url' ? 'url' : 'text') }}" name="{{ $f }}" value="{{ $val }}">
          @endif
          @if ($help)<small class="cfg__help">{{ $help }}</small>@endif
          @error($f)<small class="form-error">{{ $message }}</small>@enderror
        </label>
      @endif
    @endforeach
    <p class="small muted">Un campo vacío usa el valor por defecto del servidor.</p>
    <button class="btn" type="submit">Guardar</button>
  </form>

  @if ($tab === 'correo')
    <form method="post" action="/admin/configuracion/correo/prueba" class="cfg__extra">
      @csrf
      <p class="small muted">Guarda primero los cambios. Te enviaremos un email a {{ auth()->user()->email }}.</p>
      <button class="btn btn--ghost btn--sm" type="submit">Enviar email de prueba</button>
    </form>
  @elseif ($tab === 'pagos')
    <div class="cfg__extra">
      <p class="small muted">Webhook de Stripe (Developers → Webhooks): <code>{{ url('/stripe/webhook') }}</code><br>Eventos: <code>payment_intent.succeeded</code>, <code>setup_intent.succeeded</code>, <code>charge.refunded</code>.</p>
      <p class="small">Estado: {!! \App\Services\Billing::stripeConfigured() ? '<span class="tag tag--ok">Claves configuradas</span>' : '<span class="tag tag--ko">Sin claves</span>' !!}
        {!! config('services.stripe.webhook_secret') ? '<span class="tag tag--ok">Webhook configurado</span>' : '<span class="tag tag--pending">Falta el secreto del webhook</span>' !!}</p>
    </div>
  @elseif ($tab === 'analitica')
    <div class="cfg__extra">
      <p class="small muted">Las etiquetas se cargan en la web pública (no en el admin ni en las apps). Con el consentimiento activado, se usa el modo de consentimiento de Google y no se mide nada hasta que el visitante acepta.</p>
      <p class="small muted">En Tag Manager se pueden usar etiquetas de plantilla (GA4, Meta, Google Ads…). Las de «HTML personalizado» no funcionan por la política de seguridad de la web.</p>
    </div>
  @endif
</section>
@endsection
