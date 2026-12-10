@extends('layouts.admin')

@php use App\Support\Settings; @endphp

@section('content')
<div class="adm__head"><h1 class="h1">Configuración</h1></div>

<nav class="tabs" aria-label="Secciones de configuración">
  @foreach (Settings::GROUPS as $g => $label)
    <a href="/admin/configuracion?tab={{ $g }}" {!! $tab === $g ? 'aria-current="page"' : '' !!}>{{ $label }}</a>
  @endforeach
</nav>

<div class="cfg">
  <form method="post" action="/admin/configuracion/{{ $tab }}" class="card cfg__form" autocomplete="off">
    @csrf
    @foreach (Settings::FIELDS as $key => [$g, $label, $path, $type, $help])
      @continue($g !== $tab)
      @php $f = str_replace('.', '__', $key); $val = old($f, Settings::formValue($key)); @endphp
      <div class="cfg__row">
        @if ($type === 'bool')
          <span class="cfg__label" id="l-{{ $f }}">{{ $label }}</span>
          <div>
            <label class="switch">
              <input type="hidden" name="{{ $f }}" value="0">
              <input type="checkbox" name="{{ $f }}" value="1" aria-labelledby="l-{{ $f }}" @checked($val)>
              <span>{{ $val ? 'Activado' : 'Desactivado' }}</span>
            </label>
            @if ($help)<small class="cfg__help">{{ $help }}</small>@endif
          </div>
        @else
          <label class="cfg__label" for="{{ $f }}">{{ $label }}</label>
          <div>
            @if (str_starts_with($type, 'select:'))
              <select id="{{ $f }}" name="{{ $f }}">
                @foreach (explode('|', substr($type, 7)) as $opt)
                  <option value="{{ $opt }}" @selected((string) $val === $opt)>{{ $opt === '' ? 'Ninguno' : $opt }}</option>
                @endforeach
              </select>
            @elseif ($type === 'secret' || $type === 'password_hash')
              <input id="{{ $f }}" type="password" name="{{ $f }}" value="" autocomplete="new-password" placeholder="{{ Settings::hasSecret($key) ? 'Guardada · escribe otra para cambiarla' : 'Sin configurar' }}">
              @if ($type === 'secret' && Settings::hasSecret($key))
                <label class="cfg__clear"><input type="checkbox" name="{{ $f }}__clear" value="1"> Borrar la guardada</label>
              @endif
            @elseif ($type === 'money')
              <input id="{{ $f }}" type="text" inputmode="decimal" name="{{ $f }}" value="{{ $val }}" placeholder="0,00" style="max-width:160px">
            @elseif ($type === 'int')
              <input id="{{ $f }}" type="number" name="{{ $f }}" value="{{ $val }}" min="0" style="max-width:160px">
            @elseif ($type === 'list')
              <textarea id="{{ $f }}" name="{{ $f }}" rows="2">{{ $val }}</textarea>
            @else
              <input id="{{ $f }}" type="{{ $type === 'email' ? 'email' : ($type === 'url' ? 'url' : 'text') }}" name="{{ $f }}" value="{{ $val }}">
            @endif
            @if ($help)<small class="cfg__help">{{ $help }}</small>@endif
            @error($f)<small class="form-error">{{ $message }}</small>@enderror
          </div>
        @endif
      </div>
    @endforeach
    <div class="cfg__foot">
      <p>Si dejas un campo vacío, se usa el valor del servidor.</p>
      <button class="btn" type="submit">@icon('check') Guardar cambios</button>
    </div>
  </form>

  <aside class="cfg__side">
    @if ($tab === 'correo')
      <div class="card">
        <h2 class="h3">Probar el envío</h2>
        <p>Guarda primero los cambios. Mandaremos un email a {{ auth()->user()->email }}.</p>
        <form method="post" action="/admin/configuracion/correo/prueba">@csrf<button class="btn btn--ghost" type="submit">@icon('mail') Enviar email de prueba</button></form>
      </div>
    @elseif ($tab === 'pagos')
      <div class="card">
        <h2 class="h3">Estado</h2>
        <p>{!! \App\Services\Billing::stripeConfigured() ? '<span class="tag tag--ok">Claves configuradas</span>' : '<span class="tag tag--ko">Sin claves</span>' !!}
          {!! config('services.stripe.webhook_secret') ? '<span class="tag tag--ok">Webhook configurado</span>' : '<span class="tag tag--pending">Falta el secreto del webhook</span>' !!}</p>
        <h2 class="h3">Webhook de Stripe</h2>
        <p>En Stripe, Desarrolladores → Webhooks, crea uno con esta dirección:</p>
        <p><code>{{ url('/stripe/webhook') }}</code></p>
        <p>Eventos: <code>payment_intent.succeeded</code> <code>setup_intent.succeeded</code> <code>charge.refunded</code></p>
      </div>
    @elseif ($tab === 'analitica')
      <div class="card">
        <h2 class="h3">Cómo funciona</h2>
        <p>Las etiquetas solo se cargan en la web pública, nunca en el admin ni en las apps.</p>
        <p>Con el consentimiento activado no se mide nada hasta que el visitante pulsa «Aceptar».</p>
        <p>En Tag Manager funcionan las etiquetas de plantilla (GA4, Meta, Google Ads). Las de «HTML personalizado» no, por la política de seguridad de la web.</p>
      </div>
    @elseif ($tab === 'acceso')
      <div class="card">
        <h2 class="h3">Cuidado</h2>
        <p>Si quitas tu email de administradores perderás el acceso al admin. La aplicación no te dejará hacerlo.</p>
      </div>
    @elseif ($tab === 'avisos')
      <div class="card">
        <h2 class="h3">Qué llega</h2>
        <p>Los avisos son para el equipo, no para las familias. El resumen diario sale a las 8:15 solo si hay algo pendiente.</p>
      </div>
    @endif
  </aside>
</div>
@endsection
