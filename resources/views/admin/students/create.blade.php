@extends('layouts.admin')

@section('content')
<a class="back" href="/admin/alumnos">← Alumnos</a>
<div class="adm__head"><h1 class="h1">Nueva alta</h1></div>

<form method="post" action="/admin/alumnos" class="adm__form">
  @csrf
  <section class="card">
    <h2 class="h3">Cuenta de acceso a la app</h2>
    <p class="small muted">El email con el que se entra en la app y al que llegan los avisos y recibos. Si el alumno es menor, normalmente es el de su madre o padre. Si el email ya existe, el alumno se añade a esa cuenta (p. ej. un hermano).</p>
    <div class="cols">
      <label class="field"><span>Email de acceso</span><input type="email" name="email" value="{{ old('email', $guardian?->email) }}" required></label>
      <label class="field"><span>Teléfono</span><input type="tel" name="phone" value="{{ old('phone', $guardian?->phone) }}" maxlength="30"></label>
      <label class="field"><span>Nombre en los recibos <small>si no, el del alumno</small></span><input type="text" name="name" value="{{ old('name', $guardian?->name) }}" maxlength="120"></label>
      <label class="field"><span>NIF en los recibos <small>opcional</small></span><input type="text" name="tax_id" value="{{ old('tax_id', $guardian?->tax_id) }}" maxlength="20"></label>
    </div>
    <label class="field"><span>Dirección</span><input type="text" name="address" value="{{ old('address', $guardian?->address) }}" maxlength="190"></label>
  </section>

  <section class="card">
    <h2 class="h3">Alumno</h2>
    <label class="switch"><input type="checkbox" name="self" value="1" @checked(old('self'))> El email de acceso es del propio alumno (adulto)</label>
    <div class="cols">
      <label class="field"><span>Nombre</span><input type="text" name="first_name" value="{{ old('first_name') }}" required maxlength="80"></label>
      <label class="field"><span>Apellidos</span><input type="text" name="last_name" value="{{ old('last_name') }}" required maxlength="120"></label>
      <label class="field"><span>Fecha de nacimiento</span><input type="date" name="birthdate" value="{{ old('birthdate') }}"></label>
      <label class="field"><span>Nivel <small>si ya se conoce</small></span>
        <select name="level_id"><option value="">Sin nivel (hará prueba)</option>@foreach ($levels as $l)<option value="{{ $l->id }}" @selected(old('level_id') == $l->id)>{{ $l->name }}</option>@endforeach</select>
      </label>
    </div>
    <p class="field"><span>Modalidad</span></p>
    <div class="radios">@foreach (config('school.modalities') as $k => $v)<label><input type="radio" name="modality" value="{{ $k }}" @checked(old('modality', 'clasico') === $k)><span>{{ $v }}</span></label>@endforeach</div>
    <p class="field"><span>Clases por semana</span></p>
    <div class="radios">@foreach ([1, 2] as $w)<label><input type="radio" name="weekly" value="{{ $w }}" @checked((int) old('weekly', 1) === $w)><span>{{ $w }}</span></label>@endforeach</div>
    <p class="field"><span>Forma de pago</span></p>
    <div class="radios">@foreach (config('school.period_labels') as $k => $v)<label><input type="radio" name="period" value="{{ $k }}" @checked(old('period', 'mensual') === $k)><span>{{ $v }}</span></label>@endforeach</div>
    @include('admin.students._more', ['s' => new \App\Models\Student()])
    <label class="field"><span>Notas internas</span><textarea name="notes" rows="2">{{ old('notes') }}</textarea></label>
  </section>

  <section class="card">
    <h2 class="h3">Pago inicial</h2>
    <label class="switch"><input type="checkbox" name="enrollment" value="1" @checked(old('enrollment', true))> Cobrar matrícula ({{ money(config('school.enrollment_fee_cents')) }})</label>
    <p class="small muted">Se añade la parte proporcional de la cuota hasta el siguiente cobro (mensual: {{ $prorata }}; trimestral y anual, por semanas hasta el siguiente trimestre o hasta el 1 de octubre). El importe se recalcula el día que se pague.</p>
    <span class="field"><span>Cómo paga</span></span>
    <div class="radios">
      <label><input type="radio" name="cobro" value="tarjeta" @checked(old('cobro', 'tarjeta') === 'tarjeta')><span>Con tarjeta</span></label>
      <label><input type="radio" name="cobro" value="enmano" @checked(old('cobro') === 'enmano')><span>Ya lo ha pagado en mano</span></label>
      <label><input type="radio" name="cobro" value="pendiente" @checked(old('cobro') === 'pendiente')><span>Lo dejo pendiente de pago</span></label>
    </div>
    <div class="cobro cobro--tarjeta">
      <label class="switch"><input type="checkbox" name="send" value="1" @checked(old('send', true))> Enviar email a la cuenta para que añada su tarjeta y pague</label>
      <p class="small muted">Las cuotas siguientes se cobrarán solas en esa tarjeta el día {{ config('school.billing_day') }}.</p>
    </div>
    <div class="cobro cobro--enmano">
      <label class="field field--short"><span>Forma de pago</span><select name="method">@foreach (\App\Services\Billing::MANUAL_METHODS as $m)<option value="{{ $m }}" @selected(old('method') === $m)>{{ ucfirst($m) }}</option>@endforeach</select></label>
    </div>
    <div class="cobro cobro--enmano cobro--pendiente">
      <label class="switch"><input type="checkbox" name="manual" value="1" @checked(old('manual', true))> Cobrar también las próximas cuotas en mano (no se cobrarán con tarjeta: quedarán pendientes de pago cada mes)</label>
    </div>
  </section>

  <button class="btn btn--lg" type="submit">Dar de alta</button>
</form>
@endsection
