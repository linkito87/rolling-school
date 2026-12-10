@extends('layouts.admin', ['scripts' => ['alta.js']])

@php
$cfg = [
  'prices' => $prices, 'fee' => (int) config('school.enrollment_fee_cents'), 'prorata' => $prorata,
  'modalities' => config('school.modalities'), 'periods' => config('school.period_labels'),
  'discounts' => $discounts->mapWithKeys(fn ($d) => [$d->id => ['label' => $d->label(), 'percent' => $d->percent, 'amount' => $d->amount_cents, 'once' => $d->isOnce()]]),
];
$cobro = old('cobro', 'tarjeta');
@endphp

@section('content')
<a class="back" href="/admin/alumnos">← Alumnos</a>
<div class="adm__head"><h1 class="h1">Nueva alta</h1></div>

<form method="post" action="/admin/alumnos" class="alta" data-alta='@json($cfg)'>
  @csrf
  <div class="alta__main">

    <section class="card alta__sec">
      <header class="alta__h"><span class="alta__n">1</span><div><h2 class="h3">Alumno</h2><p>Quién viene a clase.</p></div></header>
      <div class="alta__grid">
        <label class="field"><span>Nombre</span><input type="text" name="first_name" value="{{ old('first_name') }}" required maxlength="80" autocomplete="off" data-sum-name></label>
        <label class="field"><span>Apellidos</span><input type="text" name="last_name" value="{{ old('last_name') }}" required maxlength="120" autocomplete="off" data-sum-name></label>
        <label class="field"><span>Fecha de nacimiento</span><input type="date" name="birthdate" value="{{ old('birthdate') }}"></label>
        <label class="field"><span>Género</span>
          <select name="gender"><option value="">Sin indicar</option>@foreach (\App\Models\Student::GENDERS as $k => $v)<option value="{{ $k }}" @selected(old('gender') === $k)>{{ $v }}</option>@endforeach</select></label>
        <div class="field"><span>Documento</span>
          <div class="alta__doc">
            <select name="document_type" aria-label="Tipo de documento"><option value="">Tipo</option>@foreach (\App\Models\Student::DOCUMENTS as $k => $v)<option value="{{ $k }}" @selected(old('document_type') === $k)>{{ $v }}</option>@endforeach</select>
            <input type="text" name="document_number" value="{{ old('document_number') }}" maxlength="30" autocomplete="off" aria-label="Número de documento" placeholder="Número">
          </div>
        </div>
        <label class="field"><span>Fecha de alta</span><input type="date" name="enrolled_on" value="{{ old('enrolled_on', today()->toDateString()) }}"></label>
      </div>
    </section>

    <section class="card alta__sec">
      <header class="alta__h"><span class="alta__n">2</span><div><h2 class="h3">Persona de contacto</h2><p>A quién llamamos si hace falta. Si es menor, su madre, padre o tutor. Opcional.</p></div></header>
      <div class="alta__grid alta__grid--3">
        <label class="field"><span>Nombre</span><input type="text" name="contact_first_name" value="{{ old('contact_first_name') }}" maxlength="80" autocomplete="off"></label>
        <label class="field"><span>Apellidos</span><input type="text" name="contact_last_name" value="{{ old('contact_last_name') }}" maxlength="120" autocomplete="off"></label>
        <label class="field"><span>Teléfono</span><input type="tel" name="contact_phone" value="{{ old('contact_phone') }}" maxlength="30" autocomplete="off"></label>
      </div>
    </section>

    <section class="card alta__sec">
      <header class="alta__h"><span class="alta__n">3</span><div><h2 class="h3">Acceso a la app</h2><p>El email con el que entra en la app y al que llegan los avisos y los recibos.</p></div></header>
      @if ($guardian)
        <div class="alta__account">
          <div><strong>{{ $guardian->email }}</strong><small>{{ $guardian->displayName() }} · ya tiene {{ $guardian->students()->count() }} {{ $guardian->students()->count() === 1 ? 'alumno' : 'alumnos' }}. El nuevo alumno se añade a esta cuenta.</small></div>
          <a class="btn btn--ghost btn--sm" href="/admin/alumnos/nuevo">Usar otra cuenta</a>
        </div>
        <input type="hidden" name="email" value="{{ $guardian->email }}">
      @else
        <div class="alta__grid">
          <label class="field"><span>Email de acceso</span><input type="email" name="email" value="{{ old('email') }}" required autocomplete="off"><small>Si ya existe, el alumno se añade a esa cuenta (p. ej. hermanos).</small></label>
          <label class="field"><span>Teléfono</span><input type="tel" name="phone" value="{{ old('phone') }}" maxlength="30" autocomplete="off"></label>
        </div>
        <details class="alta__more" @if (old('name') || old('tax_id') || old('address')) open @endif>
          <summary>Datos para los recibos <small>opcional</small></summary>
          <div class="alta__grid">
            <label class="field"><span>Nombre en los recibos</span><input type="text" name="name" value="{{ old('name') }}" maxlength="120" placeholder="Si no, el del alumno"></label>
            <label class="field"><span>NIF</span><input type="text" name="tax_id" value="{{ old('tax_id') }}" maxlength="20"></label>
            <label class="field alta__wide"><span>Dirección</span><input type="text" name="address" value="{{ old('address') }}" maxlength="190"></label>
          </div>
        </details>
      @endif
    </section>

    <section class="card alta__sec">
      <header class="alta__h"><span class="alta__n">4</span><div><h2 class="h3">Clases y cuota</h2><p>La clase concreta se asigna después, desde su ficha o el calendario.</p></div></header>
      <div class="alta__rows">
        <div class="alta__row"><span class="alta__label">Modalidad</span>
          <div class="radios">@foreach (config('school.modalities') as $k => $v)<label><input type="radio" name="modality" value="{{ $k }}" @checked(old('modality', 'clasico') === $k)><span>{{ $v }}</span></label>@endforeach</div></div>
        <div class="alta__row"><span class="alta__label">Clases por semana</span>
          <div class="radios">@foreach ([1, 2] as $w)<label><input type="radio" name="weekly" value="{{ $w }}" @checked((int) old('weekly', 1) === $w)><span>{{ $w }} {{ $w === 1 ? 'clase' : 'clases' }}</span></label>@endforeach</div></div>
        <div class="alta__row"><span class="alta__label">Pago</span>
          <div class="radios">@foreach (config('school.period_labels') as $k => $v)<label><input type="radio" name="period" value="{{ $k }}" @checked(old('period', 'mensual') === $k)><span>{{ $v }} <b class="alta__price" data-price-for="{{ $k }}"></b></span></label>@endforeach</div></div>
        <div class="alta__row"><span class="alta__label">Nivel</span>
          <select name="level_id" class="alta__select"><option value="">Sin nivel (hará prueba)</option>@foreach ($levels as $l)<option value="{{ $l->id }}" @selected(old('level_id') == $l->id)>{{ $l->name }}</option>@endforeach</select></div>
        <div class="alta__row"><span class="alta__label">Descuento</span>
          @if ($discounts->isEmpty())
            <span class="small muted">No hay ninguno creado. Se crean en <a href="/admin/ajustes">Tarifas y condiciones</a>.</span>
          @else
            <select name="discount_id" class="alta__select"><option value="">Sin descuento</option>@foreach ($discounts as $d)<option value="{{ $d->id }}" @selected(old('discount_id') == $d->id) @disabled($d->isSpent())>{{ $d->optionLabel() }}</option>@endforeach</select>
          @endif</div>
      </div>
    </section>

    <section class="card alta__sec">
      <header class="alta__h"><span class="alta__n">5</span><div><h2 class="h3">Primer pago</h2><p>Matrícula y la parte de la cuota hasta el siguiente día {{ config('school.billing_day') }}.</p></div></header>
      <label class="switch"><input type="checkbox" name="enrollment" value="1" @checked(old('enrollment', true)) data-sum-fee> Cobrar matrícula ({{ money(config('school.enrollment_fee_cents')) }})</label>
      <div class="paycards" role="radiogroup" aria-label="Cómo paga">
        <label class="paycard"><input type="radio" name="cobro" value="tarjeta" @checked($cobro === 'tarjeta')>
          <span><strong>Con tarjeta</strong><small>Le llega un email para aceptar las condiciones, añadir la tarjeta y pagar. Las siguientes cuotas se cobran solas.</small></span></label>
        <label class="paycard"><input type="radio" name="cobro" value="enmano" @checked($cobro === 'enmano')>
          <span><strong>Ya lo ha pagado</strong><small>En efectivo, Bizum o transferencia. Indicas el día que pagó y si se le envía el recibo.</small></span></label>
        <label class="paycard"><input type="radio" name="cobro" value="pendiente" @checked($cobro === 'pendiente')>
          <span><strong>Pendiente de pago</strong><small>No se envía nada. Lo cobras cuando venga.</small></span></label>
      </div>
      <div class="cobro cobro--tarjeta alta__sub">
        <label class="switch"><input type="checkbox" name="send" value="1" @checked(old('send', true))> Enviar el email ahora</label>
      </div>
      <div class="cobro cobro--enmano alta__sub">
        <div class="alta__grid">
          <label class="field"><span>Cómo lo ha pagado</span><select name="method">@foreach (\App\Services\Billing::MANUAL_METHODS as $m)<option value="{{ $m }}" @selected(old('method') === $m)>{{ ucfirst($m) }}</option>@endforeach</select></label>
          <label class="field"><span>Fecha de pago</span><input type="date" name="paid_on" value="{{ old('paid_on', today()->toDateString()) }}" max="{{ today()->toDateString() }}"></label>
        </div>
        <label class="switch"><input type="checkbox" name="receipt" value="1" @checked(old('receipt', true)) data-sum-receipt> Enviar el recibo por email</label>
      </div>
      <div class="cobro cobro--enmano cobro--pendiente alta__sub">
        <label class="switch"><input type="checkbox" name="manual" value="1" @checked(old('manual', true))> Las próximas cuotas también en mano <small class="muted">(cada día {{ config('school.billing_day') }} quedan pendientes de pago y se le avisa)</small></label>
      </div>
    </section>

    <section class="card alta__sec">
      <label class="field mb-0"><span>Notas internas <small>solo las ve el equipo</small></span><textarea name="notes" rows="2">{{ old('notes') }}</textarea></label>
    </section>
  </div>

  <aside class="alta__aside">
    <div class="card alta__sum" data-summary>
      <p class="alta__sum-k">Resumen</p>
      <p class="alta__sum-name" data-sum-out="name">Nuevo alumno</p>
      <p class="alta__sum-plan" data-sum-out="plan"></p>
      <dl class="alta__sum-dl">
        <div><dt>Cuota</dt><dd data-sum-out="price">—</dd></div>
        <div data-sum-row="discount" hidden><dt data-sum-out="disclabel">Descuento</dt><dd data-sum-out="discount">—</dd></div>
        <div class="alta__sum-sep"><dt>Matrícula</dt><dd data-sum-out="fee">—</dd></div>
        <div><dt data-sum-out="prolabel">Parte proporcional</dt><dd data-sum-out="prorata">—</dd></div>
        <div class="alta__sum-total"><dt>Primer pago</dt><dd data-sum-out="total">—</dd></div>
      </dl>
      <p class="alta__sum-note" data-sum-out="next"></p>
      <button class="btn btn--lg btn--block" type="submit">@icon('plus') Dar de alta</button>
      <p class="alta__sum-note" data-sum-out="after"></p>
    </div>
  </aside>
</form>
@endsection
