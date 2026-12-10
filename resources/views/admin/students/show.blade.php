@extends('layouts.admin', ['scripts' => ['tabs.js']])

@php
$sub = $student->subscription;
$own = $student->groups->pluck('id')->all();
$acc = $student->guardian;
$tabs = ['clases' => 'Clases', 'pagos' => 'Cuota y pagos', 'datos' => 'Datos', 'acceso' => 'Acceso a la app', 'historial' => 'Historial'];
$tab = array_key_exists((string) request('tab'), $tabs) ? request('tab') : 'clases';
$open = $payments->filter(fn ($p) => $p->isOpen());
$termsV = \App\Support\Terms::version();
@endphp

@section('content')
<a class="back" href="/admin/alumnos">← Alumnos</a>

<header class="sf__head">
  <div class="sf__id">
    <span class="sf__avatar" aria-hidden="true">{{ mb_substr($student->first_name, 0, 1) }}{{ mb_substr($student->last_name, 0, 1) }}</span>
    <div>
      <h1 class="h1">{{ $student->fullName() }}</h1>
      <div class="sf__tags">
        <span class="tag tag--{{ $student->status }}">{{ $student->statusLabel() }}</span>
        <span class="tag">{{ modality_label($student->modality) }}</span>
        <span class="tag">{{ $student->level?->name ?? 'Sin nivel' }}</span>
        @if ($student->isMinor())<span class="tag tag--dark">Menor · {{ $student->age() }} años</span>@elseif ($student->age() !== null)<span class="tag">{{ $student->age() }} años</span>@endif
        @foreach ($student->tags ?? [] as $t)<span class="tag tag--label">{{ $t }}</span>@endforeach
      </div>
    </div>
  </div>
  @unless ($acc->isStaff())
  <div class="sf__actions">
    <form method="post" action="/admin/titulares/{{ $acc->id }}/enlace" data-confirm-title="¿Enviar enlace de acceso?" data-confirm="Le llegará a {{ $acc->email }} un botón para entrar en la app sin código. Sirve una vez y caduca en 48 horas." data-confirm-ok="Enviar enlace" data-confirm-tone="neutral">@csrf<button class="btn btn--ghost btn--sm" type="submit">Enviar enlace de acceso</button></form>
    <form method="post" action="/admin/titulares/{{ $acc->id }}/ver">@csrf<button class="btn btn--sm" type="submit">Ver su app</button></form>
  </div>
  @endunless
</header>

<dl class="sf__facts">
  <div><dt>Cuota</dt><dd>@if ($sub){{ money($sub->amount_cents) }} <small>{{ $sub->planLabel() }}</small>@else — @endif</dd></div>
  <div><dt>Próximo cobro</dt><dd>@if ($sub?->next_charge_on){{ fmt_date($sub->next_charge_on) }} <small>{{ \App\Models\Subscription::MODES[$sub->billing_mode] ?? '' }}</small>@elseif ($sub?->ends_on) Baja el {{ fmt_date($sub->ends_on) }} @else — @endif</dd></div>
  <div><dt>{{ $student->groups->count() > 1 ? 'Clases' : 'Clase' }}</dt><dd>@if ($student->groups->isEmpty())<span class="muted">Sin clase asignada</span>@else{{ $student->groups->sortBy('weekday')->map(fn ($g) => DAY_SHORT[$g->weekday].' '.substr($g->starts_at, 0, 5))->join(' · ') }} <small>{{ $student->groups->first()->level?->name ?? 'Todos los niveles' }}{{ $student->groups->first()->monitor ? ' · '.$student->groups->first()->monitor->displayName() : '' }}</small>@endif</dd></div>
  <div><dt>Pendiente</dt><dd>@if ($open->isNotEmpty())<a href="?tab=pagos" class="sf__due">{{ money($open->sum('amount_cents')) }}</a>@else <span class="muted">Nada</span> @endif</dd></div>
</dl>

<div class="sf" data-tabs>
  <nav class="sf__tabs" role="tablist" aria-label="Ficha del alumno">
    @foreach ($tabs as $k => $label)
      <a href="?tab={{ $k }}" role="tab" data-tab="{{ $k }}" aria-selected="{{ $tab === $k ? 'true' : 'false' }}">{{ $label }}@if ($k === 'pagos' && $open->isNotEmpty())<b class="sf__count">{{ $open->count() }}</b>@endif</a>
    @endforeach
  </nav>

  {{-- ================= Clases ================= --}}
  <section class="sf__panel" data-panel="clases" role="tabpanel" @if ($tab !== 'clases') hidden @endif>
    <div class="sf__cols">
      <div>
        @php $showTrial = $student->trialSession || in_array($student->status, ['trial', 'pending_payment'], true); @endphp
        @if ($showTrial && $student->status !== 'active')
        <section class="card" id="prueba">
          <h2 class="h3">Clase de prueba</h2>
          @if ($student->trialSession)
            @php $att = $student->attendances->firstWhere('class_session_id', $student->trial_session_id); @endphp
            <div class="sf__line">
              <div><strong>{{ $student->trialSession->label() }}</strong><small>{{ modality_label($student->trialSession->group->modality) }} · {{ $student->trialSession->group->level?->name ?? 'Todos los niveles' }}</small></div>
              {!! $att ? '<span class="tag tag--ok">Asistió</span>' : ($student->trialSession->date->isPast() ? '<span class="tag tag--ko">Sin asistencia marcada</span>' : '<span class="tag">Pendiente</span>') !!}
            </div>
          @else
            <p class="muted">Sin clase de prueba asignada.</p>
          @endif
          <details class="sf__more" @if (! $student->trialSession && $student->status !== 'active') open @endif>
            <summary>{{ $student->trialSession ? 'Cambiar clase de prueba' : 'Elegir clase de prueba' }}</summary>
            <form method="post" action="/admin/alumnos/{{ $student->id }}/prueba">
              @csrf
              <div class="slotpick">
                @foreach ($trialDates as $t)
                  @php $g = $t['group']; @endphp
                  @if ($g->modality === $student->modality)
                    <label><input type="radio" name="slot" value="{{ $g->id }}|{{ $t['date']->toDateString() }}" required><span>{{ DAY_SHORT[$t['date']->dayOfWeekIso] }} {{ fmt_day($t['date']) }} · {{ $g->time() }} · {{ $g->level?->name ?? 'Todos' }}{{ $g->monitor ? ' · '.$g->monitor->displayName() : '' }}</span></label>
                  @endif
                @endforeach
              </div>
              <div class="sf__save">
                <button class="btn btn--sm btn--ghost" type="submit" name="notify" value="0">Guardar</button>
                <button class="btn btn--sm" type="submit" name="notify" value="1">Guardar y avisar por email</button>
              </div>
            </form>
            @if ($student->trialSession)
              <form method="post" action="/admin/alumnos/{{ $student->id }}/prueba" data-confirm-title="¿Quitar la clase de prueba?" data-confirm="No se avisa a la familia." data-confirm-ok="Quitar" data-confirm-tone="neutral">@csrf<button class="link link--danger" type="submit">Quitar clase de prueba</button></form>
            @endif
          </details>
        </section>

        @endif
        <section class="card" id="grupos">
          <h2 class="h3">Nivel y clase fija</h2>
          <form method="post" action="/admin/alumnos/{{ $student->id }}/grupos">
            @csrf
            <label class="field field--short"><span>Nivel</span>
              <select name="level_id"><option value="">Sin nivel</option>@foreach ($levels as $l)<option value="{{ $l->id }}" @selected($student->level_id === $l->id)>{{ $l->name }}</option>@endforeach</select>
            </label>
            <p class="field"><span>Clases <small>({{ $sub?->weekly ?? 1 }} a la semana · {{ modality_label($student->modality) }})</small></span></p>
            <div class="groupchecks">
              @foreach ($groups as $g)
                @php $count = $g->activeStudents()->count(); @endphp
                <label @if ($g->modality !== $student->modality && ! in_array($g->id, $own)) hidden @endif>
                  <input type="checkbox" name="groups[]" value="{{ $g->id }}" @checked(in_array($g->id, $own))>
                  <span>{{ $g->label() }}</span>
                  <small class="{{ $count >= $g->capacity ? 'is-full' : '' }}">{{ $count }}/{{ $g->capacity }}</small>
                </label>
              @endforeach
            </div>
            @if ($student->status === 'trial' && $sub?->status !== 'active')<p class="small muted mt-s">Pasará a activo cuando su suscripción esté pagada.</p>@endif
            <div class="sf__save">
              <button class="btn btn--sm btn--ghost" type="submit" name="notify" value="0">Guardar</button>
              <button class="btn btn--sm" type="submit" name="notify" value="1">Guardar y avisar por email</button>
            </div>
          </form>
        </section>
        @if ($showTrial && $student->status === 'active')
        <section class="card" id="prueba">
          <h2 class="h3">Clase de prueba</h2>
          @if ($student->trialSession)
            @php $att = $student->attendances->firstWhere('class_session_id', $student->trial_session_id); @endphp
            <div class="sf__line">
              <div><strong>{{ $student->trialSession->label() }}</strong><small>{{ modality_label($student->trialSession->group->modality) }} · {{ $student->trialSession->group->level?->name ?? 'Todos los niveles' }}</small></div>
              {!! $att ? '<span class="tag tag--ok">Asistió</span>' : ($student->trialSession->date->isPast() ? '<span class="tag tag--ko">Sin asistencia marcada</span>' : '<span class="tag">Pendiente</span>') !!}
            </div>
          @else
            <p class="muted">Sin clase de prueba asignada.</p>
          @endif
          <details class="sf__more" @if (! $student->trialSession && $student->status !== 'active') open @endif>
            <summary>{{ $student->trialSession ? 'Cambiar clase de prueba' : 'Elegir clase de prueba' }}</summary>
            <form method="post" action="/admin/alumnos/{{ $student->id }}/prueba">
              @csrf
              <div class="slotpick">
                @foreach ($trialDates as $t)
                  @php $g = $t['group']; @endphp
                  @if ($g->modality === $student->modality)
                    <label><input type="radio" name="slot" value="{{ $g->id }}|{{ $t['date']->toDateString() }}" required><span>{{ DAY_SHORT[$t['date']->dayOfWeekIso] }} {{ fmt_day($t['date']) }} · {{ $g->time() }} · {{ $g->level?->name ?? 'Todos' }}{{ $g->monitor ? ' · '.$g->monitor->displayName() : '' }}</span></label>
                  @endif
                @endforeach
              </div>
              <div class="sf__save">
                <button class="btn btn--sm btn--ghost" type="submit" name="notify" value="0">Guardar</button>
                <button class="btn btn--sm" type="submit" name="notify" value="1">Guardar y avisar por email</button>
              </div>
            </form>
            @if ($student->trialSession)
              <form method="post" action="/admin/alumnos/{{ $student->id }}/prueba" data-confirm-title="¿Quitar la clase de prueba?" data-confirm="No se avisa a la familia." data-confirm-ok="Quitar" data-confirm-tone="neutral">@csrf<button class="link link--danger" type="submit">Quitar clase de prueba</button></form>
            @endif
          </details>
        </section>

        @endif
      </div>

      <section class="card">
        <h2 class="h3">Asistencia</h2>
        @if ($attendances->isEmpty())
          <p class="muted">Sin asistencias registradas.</p>
        @else
          <ul class="sf__list">
            @foreach ($attendances as $a)
              <li><span>{{ $a->session->label() }}<small>{{ $a->session->group->label(false) }}</small></span><span class="tag tag--{{ $a->kind }}">{{ \App\Models\Attendance::KINDS[$a->kind] }}</span></li>
            @endforeach
          </ul>
        @endif
        @if ($absences->isNotEmpty())
          <h3 class="sf__sub">Avisos de ausencia</h3>
          <ul class="sf__list">
            @foreach ($absences as $a)
              <li><span>{{ $a->session->label() }}<small>Avisado {{ fmt_date($a->created_at, true) }}</small></span><small class="sf__right">{{ $a->recoverySession ? 'Recupera '.$a->recoverySession->label() : ($a->isOpen() ? 'Por recuperar hasta '.fmt_date($a->recover_until) : 'Caducada') }}</small></li>
            @endforeach
          </ul>
        @endif
      </section>
    </div>
  </section>

  {{-- ================= Cuota y pagos ================= --}}
  <section class="sf__panel" data-panel="pagos" role="tabpanel" @if ($tab !== 'pagos') hidden @endif>
    @if ($sub)
      <section class="card">
        <div class="sf__cardhead">
          <h2 class="h3">Suscripción</h2>
          <span class="tag tag--{{ $sub->status }}">{{ $sub->statusLabel() }}</span>
        </div>
        <dl class="sf__kv">
          <div><dt>Tarifa</dt><dd>{{ $sub->planLabel() }}</dd></div>
          <div><dt>Importe</dt><dd>{{ money($sub->amount_cents) }}</dd></div>
          <div><dt>Periodo pagado</dt><dd>{{ $sub->current_period_start ? fmt_date($sub->current_period_start).' – '.fmt_date($sub->current_period_end) : '—' }}</dd></div>
          <div><dt>Próximo cobro</dt><dd>{{ fmt_date($sub->next_charge_on) ?: '—' }}</dd></div>
          <div><dt>Forma de cobro</dt><dd>{{ \App\Models\Subscription::MODES[$sub->billing_mode] ?? $sub->billing_mode }}</dd></div>
          <div><dt>Tarjeta</dt><dd>{{ $acc->cardLabel() }}</dd></div>
          @if ($sub->ends_on)<div><dt>Baja</dt><dd>{{ fmt_date($sub->ends_on) }}</dd></div>@endif
        </dl>
        <details class="sf__more">
          <summary>Editar suscripción</summary>
          <form method="post" action="/admin/alumnos/{{ $student->id }}/suscripcion">
            @csrf
            <div class="sf__grid sf__grid--4">
              <label class="field"><span>Clases/semana</span><select name="weekly">@foreach ([1, 2] as $w)<option value="{{ $w }}" @selected($sub->weekly == $w)>{{ $w }}</option>@endforeach</select></label>
              <label class="field"><span>Periodo</span><select name="period">@foreach (config('school.period_labels') as $k => $v)<option value="{{ $k }}" @selected($sub->period === $k)>{{ $v }}</option>@endforeach</select></label>
              <label class="field"><span>Importe (€)</span><input type="number" step="0.01" name="amount" value="{{ number_format($sub->amount_cents / 100, 2, '.', '') }}"></label>
              <label class="field"><span>Estado</span><select name="status">@foreach (\App\Models\Subscription::STATUSES as $k => $v)<option value="{{ $k }}" @selected($sub->status === $k)>{{ $v }}</option>@endforeach</select></label>
              <label class="field"><span>Próximo cobro</span><input type="date" name="next_charge_on" value="{{ $sub->next_charge_on?->toDateString() }}"></label>
              <label class="field"><span>Forma de cobro</span><select name="billing_mode">@foreach (\App\Models\Subscription::MODES as $k => $v)<option value="{{ $k }}" @selected($sub->billing_mode === $k)>{{ $v }}</option>@endforeach</select></label>
              <label class="field"><span>Baja programada</span><input type="date" name="ends_on" value="{{ $sub->ends_on?->toDateString() }}"></label>
            </div>
            <p class="small muted">Si cambias clases o periodo se aplica la tarifa vigente, salvo que pongas otro importe.</p>
            <button class="btn btn--sm" type="submit">Guardar suscripción</button>
          </form>
        </details>
      </section>
    @endif

    <section class="card sf__pay">
      <div class="sf__cardhead"><h2 class="h3">Pagos</h2><span class="muted small">{{ $payments->count() }} {{ $payments->count() === 1 ? 'pago' : 'pagos' }}</span></div>
      @if ($payments->isEmpty())
        <p class="muted">Sin pagos.</p>
      @else
        <div class="tablewrap"><table class="table">
          <thead><tr><th>Fecha</th><th>Concepto</th><th class="num">Importe</th><th>Estado</th><th>Forma de pago</th><th></th></tr></thead>
          <tbody>
          @foreach ($payments->sortByDesc(fn ($p) => $p->paid_at ?? $p->created_at) as $p)
            <tr>
              <td>{{ fmt_date($p->paid_at ?? $p->created_at) }}<small>{{ \App\Models\Payment::KINDS[$p->kind] ?? $p->kind }}</small></td>
              <td><a href="/admin/pagos/{{ $p->id }}">{{ $p->summary() }}</a>@if ($p->number)<small>Recibo {{ $p->number }}</small>@endif</td>
              <td class="num"><strong>{{ money($p->amount_cents) }}</strong>@if ($p->refunded_cents)<small>Devuelto {{ money($p->refunded_cents) }}</small>@endif</td>
              <td><span class="tag tag--{{ $p->status }}">{{ $p->statusLabel() }}</span></td>
              <td>{{ $p->method ? ucfirst($p->method) : ($p->status === 'paid' || $p->status === 'refunded' ? 'Tarjeta' : '—') }}</td>
              <td class="t-right sf__payact">
                @if ($p->isOpen())
                  <button type="button" class="btn btn--sm" data-cash="/admin/pagos/{{ $p->id }}/pagado" data-cash-amount="{{ money($p->amount_cents) }}" data-cash-email="{{ $acc->email }}">Pagado en mano</button>
                  <form method="post" action="/admin/pagos/{{ $p->id }}/reenviar" data-confirm-title="¿Reenviar el enlace de pago?" data-confirm="Le llegará a {{ $acc->email }} un email con el botón para pagar {{ money($p->amount_cents) }} con tarjeta." data-confirm-ok="Enviar email" data-confirm-tone="neutral">@csrf<button class="btn btn--sm btn--ghost" type="submit">Enviar enlace de pago</button></form>
                  <button type="button" class="btn btn--sm btn--ghost" data-copy="{{ $p->payUrl() }}">Copiar enlace</button>
                @elseif ($p->number)
                  <a class="btn btn--sm btn--ghost" href="/admin/pagos/{{ $p->id }}/recibo" target="_blank">Recibo PDF</a>
                @endif
              </td>
            </tr>
          @endforeach
          </tbody>
        </table></div>
      @endif
    </section>
  </section>

  {{-- ================= Datos ================= --}}
  <section class="sf__panel" data-panel="datos" role="tabpanel" @if ($tab !== 'datos') hidden @endif>
    <form method="post" action="/admin/alumnos/{{ $student->id }}" class="sf__form">
      @csrf
      <input type="hidden" name="level_id" value="{{ $student->level_id }}">
      <section class="card">
        <h2 class="h3">Alumno</h2>
        <div class="sf__grid">
          <label class="field"><span>Nombre</span><input type="text" name="first_name" value="{{ old('first_name', $student->first_name) }}" required maxlength="80"></label>
          <label class="field"><span>Apellidos</span><input type="text" name="last_name" value="{{ old('last_name', $student->last_name) }}" required maxlength="120"></label>
        </div>
        <div class="sf__grid sf__grid--3">
          <label class="field"><span>Fecha de nacimiento</span><input type="date" name="birthdate" value="{{ old('birthdate', $student->birthdate?->toDateString()) }}"></label>
          <label class="field"><span>Género</span><select name="gender"><option value="">Sin indicar</option>@foreach (\App\Models\Student::GENDERS as $k => $v)<option value="{{ $k }}" @selected(old('gender', $student->gender) === $k)>{{ $v }}</option>@endforeach</select></label>
          <label class="field"><span>Fecha de alta</span><input type="date" name="enrolled_on" value="{{ old('enrolled_on', $student->enrolled_on?->toDateString()) }}"></label>
        </div>
        <div class="sf__grid">
          <div class="field"><span>Documento</span>
            <div class="sf__doc">
              <select name="document_type" aria-label="Tipo de documento"><option value="">Tipo</option>@foreach (\App\Models\Student::DOCUMENTS as $k => $v)<option value="{{ $k }}" @selected(old('document_type', $student->document_type) === $k)>{{ $v }}</option>@endforeach</select>
              <input type="text" name="document_number" value="{{ old('document_number', $student->document_number) }}" maxlength="30" autocomplete="off" aria-label="Número de documento" placeholder="Número">
            </div>
          </div>
          <label class="field"><span>Modalidad</span><select name="modality">@foreach (config('school.modalities') as $k => $v)<option value="{{ $k }}" @selected(old('modality', $student->modality) === $k)>{{ $v }}</option>@endforeach</select></label>
          <label class="field"><span>Email del alumno <small>opcional · no es el de acceso</small></span><input type="email" name="email" value="{{ old('email', $student->email) }}" maxlength="190"></label>
          <label class="field"><span>Teléfono del alumno <small>opcional</small></span><input type="tel" name="phone" value="{{ old('phone', $student->phone) }}" maxlength="30"></label>
        </div>
      </section>
      <section class="card">
        <h2 class="h3">Persona de contacto</h2>
        <p class="small muted sf__help">A quién llamamos si hace falta. Si es menor, su madre, padre o tutor.</p>
        <div class="sf__grid sf__grid--3">
          <label class="field"><span>Nombre</span><input type="text" name="contact_first_name" value="{{ old('contact_first_name', $student->contact_first_name) }}" maxlength="80"></label>
          <label class="field"><span>Apellidos</span><input type="text" name="contact_last_name" value="{{ old('contact_last_name', $student->contact_last_name) }}" maxlength="120"></label>
          <label class="field"><span>Teléfono</span><input type="tel" name="contact_phone" value="{{ old('contact_phone', $student->contact_phone) }}" maxlength="30"></label>
        </div>
      </section>
      <section class="card">
        <h2 class="h3">Salud y notas</h2>
        <div class="sf__grid">
          <label class="field"><span>Salud / alergias <small>lo ve el monitor</small></span><textarea name="health_notes" rows="3">{{ old('health_notes', $student->health_notes) }}</textarea></label>
          <label class="field"><span>Notas internas <small>solo el equipo</small></span><textarea name="notes" rows="3">{{ old('notes', $student->notes) }}</textarea></label>
        </div>
        <label class="switch"><input type="checkbox" name="image_consent" value="1" @checked($student->image_consent)> Autoriza el uso de imágenes de las clases</label>
      </section>
      <div class="sf__bar"><button class="btn" type="submit">Guardar datos</button></div>
    </form>

    <section class="card adm__danger">
      <h2 class="h3">Baja</h2>
      @if ($student->status === 'cancelled')
        <p class="small muted">Está de baja. Si vuelve, reactívalo y revisa su suscripción.</p>
        <form method="post" action="/admin/alumnos/{{ $student->id }}/reactivar">@csrf<button class="btn btn--sm" type="submit">Reactivar alumno</button></form>
      @else
        <div class="actions">
          @if ($sub?->current_period_end)
            <form method="post" action="/admin/alumnos/{{ $student->id }}/baja" data-confirm-title="¿Programar la baja?" data-confirm="Seguirá activo hasta el {{ fmt_date($sub->current_period_end) }} y después no se cobrarán más cuotas." data-confirm-ok="Programar baja">@csrf<input type="hidden" name="when" value="end"><button class="btn btn--sm btn--ghost" type="submit">Baja a fin de periodo</button></form>
          @endif
          <form method="post" action="/admin/alumnos/{{ $student->id }}/baja" data-confirm-title="¿Dar de baja ahora?" data-confirm="Se quitará de sus clases y no se cobrarán más cuotas." data-confirm-ok="Dar de baja">@csrf<input type="hidden" name="when" value="now"><button class="btn btn--sm btn--danger btn--ghost" type="submit">Baja inmediata</button></form>
        </div>
      @endif
      <form method="post" action="/admin/alumnos/{{ $student->id }}/eliminar" class="mt-s" data-confirm-title="¿Eliminar a {{ $student->fullName() }}?" data-confirm="Desaparecerá de los listados y no se le cobrará más. Sus pagos, recibos y asistencia se conservan." data-confirm-ok="Eliminar alumno">@csrf<button class="link link--danger" type="submit">Eliminar alumno</button></form>
    </section>
  </section>

  {{-- ================= Acceso a la app ================= --}}
  <section class="sf__panel" data-panel="acceso" role="tabpanel" @if ($tab !== 'acceso') hidden @endif>
    <div class="sf__cols">
      <section class="card">
        <h2 class="h3">Cuenta</h2>
        <p class="small muted sf__help">Con este email se entra en la app (con un código o una passkey) y llegan los avisos y recibos. Si cambias el email, a partir de ahora entrará con el nuevo.</p>
        <form method="post" action="/admin/titulares/{{ $acc->id }}">
          @csrf
          <div class="sf__grid">
            <label class="field"><span>Email de acceso</span><input type="email" name="email" value="{{ old('email', $acc->email) }}" required></label>
            <label class="field"><span>Teléfono</span><input type="tel" name="phone" value="{{ old('phone', $acc->phone) }}" maxlength="30"></label>
            <label class="field"><span>Nombre en los recibos</span><input type="text" name="name" value="{{ old('name', $acc->name) }}" required maxlength="120"></label>
            <label class="field"><span>NIF en los recibos</span><input type="text" name="tax_id" value="{{ old('tax_id', $acc->tax_id) }}" maxlength="20"></label>
            <label class="field sf__wide"><span>Dirección</span><input type="text" name="address" value="{{ old('address', $acc->address) }}" maxlength="190"></label>
          </div>
          <button class="btn btn--sm" type="submit">Guardar cuenta</button>
        </form>
        <h3 class="sf__sub">Alumnos en esta cuenta</h3>
        <ul class="sf__list">
          @foreach ($acc->students as $o)
            <li><span>@if ($o->id === $student->id)<strong>{{ $o->fullName() }}</strong>@else<a href="/admin/alumnos/{{ $o->id }}?tab=acceso">{{ $o->fullName() }}</a>@endif</span><span class="tag tag--{{ $o->status }}">{{ $o->statusLabel() }}</span></li>
          @endforeach
        </ul>
        <a class="btn btn--sm btn--ghost mt-s" href="/admin/alumnos/nuevo?titular={{ $acc->id }}">+ Añadir otro alumno a esta cuenta</a>
      </section>

      <div>
        <section class="card">
          <h2 class="h3">Cómo entra</h2>
          <dl class="sf__kv sf__kv--1">
            <div><dt>Último acceso</dt><dd>{{ $acc->last_login_at ? fmt_date($acc->last_login_at, true) : 'Todavía no ha entrado' }}</dd></div>
            @if ($termsV)<div><dt>Condiciones</dt><dd>@if (\App\Support\Terms::pending($acc))<span class="tag tag--pending_payment">Pendientes de aceptar</span>@else Aceptadas el {{ $acc->terms_accepted_at?->format('d/m/Y') }} @endif</dd></div>@endif
            <div><dt>Enlace de acceso</dt><dd>{{ $acc->login_link_expires_at?->isFuture() ? 'Enviado, válido hasta el '.fmt_date($acc->login_link_expires_at, true) : 'Ninguno activo' }}</dd></div>
          </dl>
          @if ($acc->isStaff())
          <p class="small muted mt-s">Esta cuenta es del equipo ({{ mb_strtolower(\App\Models\User::ROLES[$acc->role] ?? $acc->role) }}): no se puede ver su app ni enviarle enlaces desde aquí.</p>
          @else
          <p class="small muted mt-s">No hay contraseñas: entra con un código que le llega por email o con una passkey. Si no lo consigue, usa <strong>Enviar enlace de acceso</strong> (arriba): un botón para entrar directamente, válido una vez durante 48 horas. Con <strong>Ver su app</strong> ves lo mismo que ve la familia, sin poder cambiar nada.</p>
          @endif
        </section>

        <section class="card">
          <h2 class="h3">Passkeys</h2>
          @forelse ($acc->passkeys as $k)
            <div class="sf__line">
              <div><strong>{{ $k->name }}</strong><small>Creada el {{ fmt_date($k->created_at) }}{{ $k->last_used_at ? ' · último uso '.fmt_date($k->last_used_at) : ' · sin usar' }}</small></div>
              <form method="post" action="/admin/titulares/{{ $acc->id }}/passkeys/{{ $k->id }}/quitar" data-confirm-title="¿Quitar la passkey «{{ $k->name }}»?" data-confirm="Ya no podrá entrar con ella (p. ej. si ha perdido el móvil). Podrá seguir entrando con el código por email." data-confirm-ok="Quitar passkey">@csrf<button class="btn btn--sm btn--ghost" type="submit">Quitar</button></form>
            </div>
          @empty
            <p class="muted small">No tiene passkeys. Se añaden desde la app, en Mi cuenta, y sirven para entrar sin código.</p>
          @endforelse
        </section>
      </div>
    </div>
  </section>

  {{-- ================= Historial ================= --}}
  <section class="sf__panel" data-panel="historial" role="tabpanel" @if ($tab !== 'historial') hidden @endif>
    <section class="card">
      <div class="sf__cardhead"><h2 class="h3">Historial</h2><span class="muted small">{{ $timeline->count() }} {{ $timeline->count() === 1 ? 'apunte' : 'apuntes' }}</span></div>
      <p class="small muted sf__help">Todo lo que le ha pasado, de lo más reciente a lo más antiguo: cambios de clase y de cuota, pagos, ausencias y los emails enviados a su cuenta. La asistencia de cada día está en la pestaña Clases.</p>
      @include('admin.partials.timeline', ['events' => $timeline])
    </section>
  </section>
</div>

@include('admin.payments._cash')
@endsection
