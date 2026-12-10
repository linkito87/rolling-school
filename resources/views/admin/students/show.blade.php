@extends('layouts.admin')

@php $sub = $student->subscription; $own = $student->groups->pluck('id')->all(); @endphp

@section('content')
<a class="back" href="/admin/alumnos">← Alumnos</a>
<div class="adm__head">
  <div>
    <h1 class="h1">{{ $student->fullName() }}</h1>
    <div class="row mt-s">
      <span class="tag tag--{{ $student->status }}">{{ $student->statusLabel() }}</span>
      <span class="tag">{{ modality_label($student->modality) }}</span>
      <span class="tag">{{ $student->level?->name ?? 'Sin nivel' }}</span>
      @if ($student->isMinor())<span class="tag tag--dark">Menor · {{ $student->age() }} años</span>@elseif ($student->age() !== null)<span class="tag">{{ $student->age() }} años</span>@endif
      @foreach ($student->tags ?? [] as $t)<span class="tag tag--label">{{ $t }}</span>@endforeach
    </div>
  </div>
  <a class="btn btn--sm btn--ghost" href="/admin/titulares/{{ $student->guardian_id }}">Cuenta: {{ $student->guardian->email }}</a>
</div>

<div class="adm__grid">
  <div>
    {{-- Clase de prueba --}}
    <section class="card" id="prueba">
      <h2 class="h3">1 · Clase de prueba</h2>
      @if ($student->trialSession)
        <p>Asignada: <strong>{{ $student->trialSession->label() }}</strong> · {{ modality_label($student->trialSession->group->modality) }} · {{ $student->trialSession->group->level?->name ?? 'Todos los niveles' }}</p>
        @php $att = $student->attendances->firstWhere('class_session_id', $student->trial_session_id); @endphp
        <p class="small">{!! $att ? '<span class="tag tag--ok">Asistió</span>' : ($student->trialSession->date->isPast() ? '<span class="tag tag--ko">Sin asistencia marcada</span>' : '<span class="tag">Pendiente</span>') !!}</p>
      @else
        <p class="muted">Sin clase de prueba asignada.</p>
      @endif
      <details @if (! $student->trialSession) open @endif>
        <summary class="link">{{ $student->trialSession ? 'Cambiar clase de prueba' : 'Elegir clase de prueba' }}</summary>
        <form method="post" action="/admin/alumnos/{{ $student->id }}/prueba" class="mt-s">
          @csrf
          <div class="slotpick">
            @foreach ($trialDates as $t)
              @php $g = $t['group']; @endphp
              @if ($g->modality === $student->modality)
                <label><input type="radio" name="slot" value="{{ $g->id }}|{{ $t['date']->toDateString() }}" required><span>{{ DAY_SHORT[$t['date']->dayOfWeekIso] }} {{ fmt_day($t['date']) }} · {{ $g->time() }} · {{ $g->level?->name ?? 'Todos' }}{{ $g->monitor ? ' · '.$g->monitor->displayName() : '' }}</span></label>
              @endif
            @endforeach
          </div>
          <label class="switch mt-s"><input type="checkbox" name="notify" value="1" checked> Avisar por email</label>
          <div class="actions"><button class="btn btn--sm" type="submit">Guardar prueba</button></div>
        </form>
        @if ($student->trialSession)
          <form method="post" action="/admin/alumnos/{{ $student->id }}/prueba" class="mt-s">@csrf<button class="link link--danger" type="submit">Quitar clase de prueba</button></form>
        @endif
      </details>
    </section>

    {{-- Nivel y grupos --}}
    <section class="card" id="grupos">
      <h2 class="h3">2 · Nivel y grupo fijo</h2>
      <form method="post" action="/admin/alumnos/{{ $student->id }}/grupos">
        @csrf
        <label class="field field--short"><span>Nivel</span>
          <select name="level_id"><option value="">Sin nivel</option>@foreach ($levels as $l)<option value="{{ $l->id }}" @selected($student->level_id === $l->id)>{{ $l->name }}</option>@endforeach</select>
        </label>
        <p class="field"><span>Clases ({{ $sub?->weekly ?? 1 }} a la semana)</span></p>
        <div class="groupchecks">
          @foreach ($groups as $g)
            @php $count = $g->activeStudents()->count(); @endphp
            <label @if ($g->modality !== $student->modality && ! in_array($g->id, $own)) hidden @endif data-g-mod="{{ $g->modality }}">
              <input type="checkbox" name="groups[]" value="{{ $g->id }}" @checked(in_array($g->id, $own))>
              <span>{{ $g->label() }}</span>
              <small>{{ $count }}/{{ $g->capacity }}</small>
            </label>
          @endforeach
        </div>
        <label class="switch mt-s"><input type="checkbox" name="notify" value="1" @checked($student->status !== 'active')> Avisar por email</label>
        <div class="actions"><button class="btn btn--sm" type="submit">Guardar nivel y grupo</button></div>
        @if ($student->status === 'trial' && $sub?->status !== 'active')<p class="small muted mt-s">El alumno pasará a activo cuando su suscripción esté pagada.</p>@endif
      </form>
    </section>

    {{-- Datos --}}
    <section class="card">
      <h2 class="h3">Datos del alumno</h2>
      <form method="post" action="/admin/alumnos/{{ $student->id }}">
        @csrf
        <div class="cols">
          <label class="field"><span>Nombre</span><input type="text" name="first_name" value="{{ $student->first_name }}" required></label>
          <label class="field"><span>Apellidos</span><input type="text" name="last_name" value="{{ $student->last_name }}" required></label>
          <label class="field"><span>Nacimiento</span><input type="date" name="birthdate" value="{{ $student->birthdate?->toDateString() }}"></label>
          <label class="field"><span>Modalidad</span><select name="modality">@foreach (config('school.modalities') as $k => $v)<option value="{{ $k }}" @selected($student->modality === $k)>{{ $v }}</option>@endforeach</select></label>
          <label class="field"><span>Email del alumno</span><input type="email" name="email" value="{{ $student->email }}"></label>
          <label class="field"><span>Teléfono del alumno</span><input type="text" name="phone" value="{{ $student->phone }}"></label>
        </div>
        @include('admin.students._more', ['s' => $student])
        <input type="hidden" name="level_id" value="{{ $student->level_id }}">
        <label class="field"><span>Salud / alergias</span><textarea name="health_notes" rows="2">{{ $student->health_notes }}</textarea></label>
        <label class="field"><span>Notas internas</span><textarea name="notes" rows="2">{{ $student->notes }}</textarea></label>
        <label class="switch"><input type="checkbox" name="image_consent" value="1" @checked($student->image_consent)> Autoriza uso de imagen</label>
        <div><button class="btn btn--sm" type="submit">Guardar datos</button></div>
      </form>
    </section>

    <section class="card">
      <h2 class="h3">Asistencia</h2>
      @if ($attendances->isEmpty())
        <p class="muted">Sin asistencias registradas.</p>
      @else
        <ul class="timeline">
          @foreach ($attendances as $a)
            <li>{{ $a->session->label() }} · {{ $a->session->group->label(false) }} <span class="tag tag--{{ $a->kind }}">{{ \App\Models\Attendance::KINDS[$a->kind] }}</span></li>
          @endforeach
        </ul>
      @endif
      @if ($absences->isNotEmpty())
        <h3 class="h3 mt">Avisos de ausencia</h3>
        <ul class="timeline">
          @foreach ($absences as $a)
            <li>{{ $a->session->label() }} <small>Avisado {{ fmt_date($a->created_at, true) }} · {{ $a->recoverySession ? 'Recupera '.$a->recoverySession->label() : ($a->isOpen() ? 'Por recuperar hasta '.fmt_date($a->recover_until) : 'Caducada') }}</small></li>
          @endforeach
        </ul>
      @endif
    </section>
  </div>

  <div>
    @if ($sub)
      <section class="card">
        <h2 class="h3">Suscripción</h2>
        <dl class="dl">
          <dt>Estado</dt><dd><span class="tag tag--{{ $sub->status }}">{{ $sub->statusLabel() }}</span></dd>
          <dt>Tarifa</dt><dd>{{ $sub->planLabel() }}</dd>
          <dt>Importe</dt><dd>{{ money($sub->amount_cents) }}</dd>
          <dt>Periodo</dt><dd>{{ $sub->current_period_start ? fmt_date($sub->current_period_start).' – '.fmt_date($sub->current_period_end) : '—' }}</dd>
          <dt>Próximo cobro</dt><dd>{{ fmt_date($sub->next_charge_on) }}</dd>
          @if ($sub->ends_on)<dt>Baja</dt><dd>{{ fmt_date($sub->ends_on) }}</dd>@endif
        </dl>
        <details class="mt-s">
          <summary class="link">Editar suscripción</summary>
          <form method="post" action="/admin/alumnos/{{ $student->id }}/suscripcion" class="mt-s">
            @csrf
            <div class="cols">
              <label class="field"><span>Clases/semana</span><select name="weekly">@foreach ([1, 2] as $w)<option value="{{ $w }}" @selected($sub->weekly == $w)>{{ $w }}</option>@endforeach</select></label>
              <label class="field"><span>Periodo</span><select name="period">@foreach (config('school.period_labels') as $k => $v)<option value="{{ $k }}" @selected($sub->period === $k)>{{ $v }}</option>@endforeach</select></label>
              <label class="field"><span>Importe (€) <small>si cambia la tarifa se usa la vigente</small></span><input type="number" step="0.01" name="amount" value="{{ number_format($sub->amount_cents / 100, 2, '.', '') }}"></label>
              <label class="field"><span>Estado</span><select name="status">@foreach (\App\Models\Subscription::STATUSES as $k => $v)<option value="{{ $k }}" @selected($sub->status === $k)>{{ $v }}</option>@endforeach</select></label>
              <label class="field"><span>Próximo cobro</span><input type="date" name="next_charge_on" value="{{ $sub->next_charge_on?->toDateString() }}"></label>
              <label class="field"><span>Forma de cobro</span><select name="billing_mode">@foreach (\App\Models\Subscription::MODES as $k => $v)<option value="{{ $k }}" @selected($sub->billing_mode === $k)>{{ $v }}</option>@endforeach</select></label>
              <label class="field"><span>Baja programada</span><input type="date" name="ends_on" value="{{ $sub->ends_on?->toDateString() }}"></label>
            </div>
            <button class="btn btn--sm" type="submit">Guardar</button>
          </form>
        </details>
      </section>
    @endif

    <section class="card">
      <h2 class="h3">Pagos</h2>
      @forelse ($payments as $p)
        <div class="row row--between" style="padding:.45rem 0;border-bottom:1px solid var(--line)">
          <div><a href="/admin/pagos/{{ $p->id }}"><strong>{{ money($p->amount_cents) }}</strong></a> <small class="muted">{{ fmt_date($p->paid_at ?? $p->created_at) }}</small><br><small class="muted">{{ \Illuminate\Support\Str::limit($p->summary(), 60) }}</small></div>
          <span class="tag tag--{{ $p->status }}">{{ $p->statusLabel() }}</span>
        </div>
      @empty
        <p class="muted">Sin pagos.</p>
      @endforelse
      @php $open = $payments->first(fn ($p) => $p->isOpen()); @endphp
      @if ($open)
        <div class="actions mt-s">
          <form method="post" action="/admin/pagos/{{ $open->id }}/reenviar">@csrf<button class="btn btn--sm btn--ghost" type="submit">Reenviar enlace de pago</button></form>
        </div>
        <p class="small muted mt-s">Enlace: <code style="overflow-wrap:anywhere">{{ $open->payUrl() }}</code></p>
      @endif
    </section>

    <section class="card">
      <h2 class="h3">Cuenta de acceso</h2>
      <p><strong>{{ $student->guardian->email }}</strong><br>{{ $student->guardian->phone }}</p>
      @if ($student->contactName() || $student->contact_phone)
        <p class="small"><span class="muted">Persona de contacto:</span> {{ $student->contactName() }}@if ($student->contact_phone) · <a href="tel:{{ $student->contact_phone }}">{{ $student->contact_phone }}</a>@endif</p>
      @endif
      <p class="small">Tarjeta: {{ $student->guardian->cardLabel() }}</p>
      @if (\App\Support\Terms::version())
        <p class="small">Condiciones: @if (\App\Support\Terms::pending($student->guardian))<span class="tag tag--pending_payment">Pendientes de aceptar</span>@else aceptadas el {{ $student->guardian->terms_accepted_at?->format('d/m/Y') }} @endif</p>
      @endif
      @if ($student->guardian->students->count() > 1)
        <p class="small">Otros alumnos: @foreach ($student->guardian->students->where('id', '!=', $student->id) as $o)<a href="/admin/alumnos/{{ $o->id }}">{{ $o->first_name }}</a>@if (! $loop->last), @endif @endforeach</p>
      @endif
      <a class="btn btn--sm btn--ghost" href="/admin/alumnos/nuevo?titular={{ $student->guardian_id }}">+ Añadir otro alumno a esta cuenta</a>
    </section>

    <section class="card adm__danger">
      <h2 class="h3">Baja</h2>
      @if ($student->status === 'cancelled')
        <form method="post" action="/admin/alumnos/{{ $student->id }}/reactivar">@csrf<button class="btn btn--sm" type="submit">Reactivar alumno</button></form>
      @else
        <div class="actions">
          @if ($sub?->current_period_end)
            <form method="post" action="/admin/alumnos/{{ $student->id }}/baja" data-confirm-title="¿Programar la baja?" data-confirm="Seguirá activo hasta el final del periodo pagado y después no se cobrarán más cuotas." data-confirm-ok="Programar baja">@csrf<input type="hidden" name="when" value="end"><button class="btn btn--sm btn--ghost" type="submit">Baja a fin de periodo</button></form>
          @endif
          <form method="post" action="/admin/alumnos/{{ $student->id }}/baja" data-confirm-title="¿Dar de baja ahora?" data-confirm="Se quitará de sus grupos y no se cobrarán más cuotas." data-confirm-ok="Dar de baja">@csrf<input type="hidden" name="when" value="now"><button class="btn btn--sm btn--danger btn--ghost" type="submit">Baja inmediata</button></form>
        </div>
      @endif
      <form method="post" action="/admin/alumnos/{{ $student->id }}/eliminar" class="mt-s" data-confirm-title="¿Eliminar a {{ $student->fullName() }}?" data-confirm="Desaparecerá de los listados y no se le cobrará más. Sus pagos, recibos y asistencia se conservan." data-confirm-ok="Eliminar alumno">@csrf<button class="link link--danger" type="submit">Eliminar alumno</button></form>
    </section>
  </div>
</div>
@endsection
