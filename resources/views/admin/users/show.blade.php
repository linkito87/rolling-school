@extends('layouts.admin')

@section('content')
<a class="back" href="/admin/alumnos">← Alumnos</a>
<header class="sf__head">
  <div class="sf__id">
    <span class="sf__avatar" aria-hidden="true">{{ mb_substr($person->displayName(), 0, 1) }}</span>
    <div>
      <p class="eyebrow">Cuenta</p>
      <h1 class="h1">{{ $person->displayName() }}</h1>
    </div>
  </div>
  @unless ($person->isStaff())
  <div class="sf__actions">
    <form method="post" action="/admin/titulares/{{ $person->id }}/enlace" data-confirm-title="¿Enviar enlace de acceso?" data-confirm="Le llegará a {{ $person->email }} un botón para entrar en la app sin código. Sirve una vez y caduca en 48 horas." data-confirm-ok="Enviar enlace" data-confirm-tone="neutral">@csrf<button class="btn btn--ghost btn--sm" type="submit">@icon('mail') Enviar enlace de acceso</button></form>
    <form method="post" action="/admin/titulares/{{ $person->id }}/ver">@csrf<button class="btn btn--sm" type="submit">@icon('phone') Ver su app</button></form>
  </div>
  @endunless
</header>

<div class="sf__cols">
  <div>
    <section class="card">
      <div class="sf__cardhead"><h2 class="h3">Alumnos en esta cuenta</h2><a class="btn btn--sm btn--ghost" href="/admin/alumnos/nuevo?titular={{ $person->id }}">@icon('plus') Añadir alumno</a></div>
      @forelse ($person->students as $s)
        <div class="sf__line">
          <div><a href="/admin/alumnos/{{ $s->id }}"><strong>{{ $s->fullName() }}</strong></a><small>{{ modality_label($s->modality) }} · {{ $s->level?->name ?? 'Sin nivel' }}{{ $s->subscription ? ' · '.$s->subscription->planLabel().' · '.money($s->subscription->amount_cents) : '' }}</small></div>
          <span class="tag tag--{{ $s->status }}">{{ $s->statusLabel() }}</span>
        </div>
      @empty
        <p class="muted">Sin alumnos.</p>
      @endforelse
    </section>
    <section class="card">
      <h2 class="h3">Cómo entra</h2>
      <dl class="sf__kv">
        <div><dt>Último acceso</dt><dd>{{ $person->last_login_at ? fmt_date($person->last_login_at, true) : 'Todavía no ha entrado' }}</dd></div>
        <div><dt>Tarjeta</dt><dd>{{ $person->cardLabel() }}{{ $person->card_exp ? ' · caduca '.$person->card_exp : '' }}</dd></div>
        @if (\App\Support\Terms::version())<div><dt>Condiciones</dt><dd>@if (\App\Support\Terms::pending($person))<span class="tag tag--pending_payment">Pendientes</span>@else Aceptadas el {{ $person->terms_accepted_at?->format('d/m/Y') }} @endif</dd></div>@endif
      </dl>
      <h3 class="sf__sub">Passkeys</h3>
      @forelse ($person->passkeys as $k)
        <div class="sf__line">
          <div><strong>{{ $k->name }}</strong><small>Creada el {{ fmt_date($k->created_at) }}{{ $k->last_used_at ? ' · último uso '.fmt_date($k->last_used_at) : ' · sin usar' }}</small></div>
          <form method="post" action="/admin/titulares/{{ $person->id }}/passkeys/{{ $k->id }}/quitar" data-confirm-title="¿Quitar la passkey «{{ $k->name }}»?" data-confirm="Ya no podrá entrar con ella (p. ej. si ha perdido el móvil). Podrá seguir entrando con el código por email." data-confirm-ok="Quitar passkey">@csrf<button class="btn btn--sm btn--ghost" type="submit">@icon('x') Quitar</button></form>
        </div>
      @empty
        <p class="muted small">No tiene passkeys. Se añaden desde la app, en Mi cuenta.</p>
      @endforelse
    </section>
  </div>
  <section class="card">
    <h2 class="h3">Datos de la cuenta</h2>
    <p class="small muted sf__help">Con el email de acceso se entra en la app y llegan los avisos y recibos. Nombre, NIF y dirección salen en los recibos.</p>
    <form method="post" action="/admin/titulares/{{ $person->id }}">
      @csrf
      <div class="sf__grid">
        <label class="field sf__wide"><span>Email de acceso</span><input type="email" name="email" value="{{ old('email', $person->email) }}" required></label>
        <label class="field"><span>Nombre</span><input type="text" name="name" value="{{ old('name', $person->name) }}" required maxlength="120"></label>
        <label class="field"><span>Teléfono</span><input type="tel" name="phone" value="{{ old('phone', $person->phone) }}" maxlength="30"></label>
        <label class="field"><span>NIF</span><input type="text" name="tax_id" value="{{ old('tax_id', $person->tax_id) }}" maxlength="20"></label>
        <label class="field"><span>Dirección</span><input type="text" name="address" value="{{ old('address', $person->address) }}" maxlength="190"></label>
      </div>
      <button class="btn btn--sm" type="submit">@icon('check') Guardar cuenta</button>
    </form>
  </section>
</div>

<section class="card sf__pay">
  <div class="sf__cardhead"><h2 class="h3">Pagos</h2><span class="muted small">{{ $payments->count() }} {{ $payments->count() === 1 ? 'pago' : 'pagos' }}</span></div>
  @if ($payments->isEmpty())
    <p class="muted">Sin pagos.</p>
  @else
    <div class="tablewrap"><table class="table">
      <thead><tr><th>Fecha</th><th>Concepto</th><th>Estado</th><th class="num">Importe</th><th></th></tr></thead>
      <tbody>
      @foreach ($payments->sortByDesc(fn ($p) => $p->paid_at ?? $p->created_at) as $p)
        <tr>
          <td>{{ fmt_date($p->paid_at ?? $p->created_at) }}<small>{{ $p->number ?: (\App\Models\Payment::KINDS[$p->kind] ?? '') }}</small></td>
          <td><a href="/admin/pagos/{{ $p->id }}">{{ $p->summary() }}</a></td>
          <td><span class="tag tag--{{ $p->status }}">{{ $p->statusLabel() }}</span></td>
          <td class="num"><strong>{{ money($p->amount_cents) }}</strong></td>
          <td class="t-right">@if ($p->number)<a class="btn btn--sm btn--ghost" href="/admin/pagos/{{ $p->id }}/recibo" target="_blank">@icon('download') Recibo PDF</a>@endif</td>
        </tr>
      @endforeach
      </tbody>
    </table></div>
  @endif
</section>

<section class="card sf__pay">
  <div class="sf__cardhead"><h2 class="h3">Emails enviados</h2><span class="muted small">Los últimos {{ $mails->count() }}</span></div>
  @if ($mails->isEmpty())
    <p class="muted">Todavía no hay emails apuntados para esta cuenta.</p>
  @else
    <div class="tablewrap"><table class="table">
      <thead><tr><th>Fecha</th><th>Asunto</th><th>Tipo</th></tr></thead>
      <tbody>
        @foreach ($mails as $m)
          <tr><td class="t-nowrap">{{ fmt_date($m->created_at, true) }}</td><td>{{ $m->subject }}</td><td><span class="tag">{{ \App\Models\MailLog::KINDS[$m->kind] ?? 'Email' }}</span>@if ($m->test)<small>Modo test: no llegó a la familia</small>@endif</td></tr>
        @endforeach
      </tbody>
    </table></div>
  @endif
</section>
@endsection
