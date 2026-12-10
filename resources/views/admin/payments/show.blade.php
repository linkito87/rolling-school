@extends('layouts.admin')

@section('content')
<a class="back" href="/admin/pagos">← Pagos</a>
<div class="adm__head">
  <div><p class="eyebrow">{{ \App\Models\Payment::KINDS[$payment->kind] ?? 'Pago' }} · {{ $payment->user->displayName() }}</p><h1 class="h1">{{ money($payment->amount_cents) }} <span class="tag tag--{{ $payment->status }}">{{ $payment->statusLabel() }}</span></h1></div>
  @if ($payment->number)<a class="btn btn--sm btn--ghost" href="/admin/pagos/{{ $payment->id }}/recibo" target="_blank">@icon('download') Recibo {{ $payment->number }}</a>@endif
</div>

<div class="adm__grid">
  <section class="card">
    @php
      $editable = $payment->isOpen();
      $fee = (int) config('school.enrollment_fee_cents');
      // Alumnos de un alta pendiente a los que no se les cobra la matrícula en este cobro: se les puede añadir.
      $noFee = $editable && $fee > 0 ? $payment->items->where('kind', 'prorata')->reject(fn ($i) => $payment->items->contains(fn ($j) => $j->kind === 'enrollment' && $j->student_id === $i->student_id))->map->student->filter() : collect();
    @endphp
    <div class="sf__cardhead">
      <div><h2 class="h3">Qué se cobra</h2>@if ($editable)<p class="small muted">Todavía no está pagado: puedes quitar o añadir conceptos. La cuota sale de la suscripción y se cambia en la ficha del alumno.</p>@endif</div>
      @if ($editable)<button type="button" class="btn btn--sm btn--ghost" data-dialog="dlg-line">@icon('plus') Añadir concepto</button>@endif
    </div>
    <div class="receipt receipt--lines">
      @foreach ($payment->items as $item)
        <div>
          <span>{{ $item->description }}@if ($item->student) · <a href="/admin/alumnos/{{ $item->student_id }}?tab=pagos">ficha</a>@endif</span>
          <span class="receipt__amount">{{ money($item->amount_cents) }}</span>
          @if ($editable)
            <span class="receipt__act">
              @if ($item->removable() && $payment->items->count() > 1)
                <form method="post" action="/admin/pagos/{{ $payment->id }}/lineas/{{ $item->id }}/quitar" data-confirm-title="¿Quitar «{{ $item->description }}»?"
                  data-confirm="No se cobrará: el cobro pasa de {{ money($payment->amount_cents) }} a {{ money($payment->amount_cents - $item->amount_cents) }}. No se envía ningún email: el enlace de pago que ya tenga la familia sigue valiendo y cobrará el importe nuevo.{{ $item->kind === 'enrollment' ? ' Si te arrepientes, puedes volver a añadir la matrícula.' : '' }}"
                  data-confirm-ok="Quitar del cobro">@csrf<button class="btn btn--sm btn--ghost btn--danger" type="submit">@icon('x') Quitar</button></form>
              @elseif (! $item->removable() && $item->student)
                <a class="btn btn--sm btn--ghost" href="/admin/alumnos/{{ $item->student_id }}?tab=pagos">@icon('pencil') Cambiar cuota</a>
              @endif
            </span>
          @endif
        </div>
      @endforeach
      <div class="receipt__total"><span>Total</span><span class="receipt__amount">{{ money($payment->amount_cents) }}</span>@if ($editable)<span class="receipt__act"></span>@endif</div>
    </div>
    @foreach ($noFee as $st)
      <form class="addfee" method="post" action="/admin/pagos/{{ $payment->id }}/lineas" data-confirm-title="¿Añadir la matrícula de {{ $st->first_name }}?"
        data-confirm="El cobro pasa de {{ money($payment->amount_cents) }} a {{ money($payment->amount_cents + $fee) }}. No se envía ningún email: el enlace de pago que ya tenga la familia cobrará el importe nuevo." data-confirm-ok="Añadir matrícula" data-confirm-tone="neutral">
        @csrf<input type="hidden" name="kind" value="enrollment"><input type="hidden" name="student_id" value="{{ $st->id }}">
        <span class="small muted">A {{ $st->first_name }} no se le cobra la matrícula en este pago.</span>
        <button class="btn btn--sm btn--ghost" type="submit">@icon('plus') Añadir matrícula ({{ money($fee) }})</button>
      </form>
    @endforeach
    <dl class="dl">
      <dt>Cuenta</dt><dd><a href="/admin/titulares/{{ $payment->user_id }}">{{ $payment->user->displayName() }}</a> · {{ $payment->user->email }}</dd>
      <dt>Creado</dt><dd>{{ fmt_date($payment->created_at, true) }}</dd>
      @if ($payment->paid_at)<dt>Pagado</dt><dd>{{ fmt_date($payment->paid_at, true) }} · {{ $payment->method ?: 'tarjeta' }}</dd>@endif
      @if ($payment->attempts)<dt>Intentos con tarjeta</dt><dd>{{ $payment->attempts }}{{ $payment->last_attempt_at ? ' · último '.fmt_date($payment->last_attempt_at, true) : '' }}</dd>@endif
      @if ($payment->collector)<dt>Cobrado por</dt><dd>{{ $payment->collector->displayName() }}</dd>@endif
      @if ($payment->refunded_cents)<dt>Devuelto</dt><dd>{{ money($payment->refunded_cents) }} · {{ fmt_date($payment->refunded_at, true) }}{{ $payment->refunder ? ' · '.$payment->refunder->displayName() : '' }}<small class="muted" style="display:block">{{ $payment->refund_reason }}</small></dd>@endif
      @if ($payment->failure_message && $payment->isOpen())<dt>Error</dt><dd>{{ $payment->failure_message }}</dd>@endif
      @if ($payment->stripe_payment_intent)<dt>Stripe</dt><dd><code>{{ $payment->stripe_payment_intent }}</code></dd>@endif
    </dl>
  </section>
  <section class="card">
    <h2 class="h3">Acciones</h2>
    @if ($payment->isOpen())
      <div class="stack">
        @if ($payment->user->hasCard())
          <form method="post" action="/admin/pagos/{{ $payment->id }}/cobrar" data-confirm="¿Cobrar {{ money($payment->amount_cents) }} con la tarjeta {{ $payment->user->cardLabel() }}?" data-confirm-ok="Cobrar" data-confirm-tone="neutral">@csrf<button class="btn btn--block" type="submit">@icon('euro') Cobrar con tarjeta ({{ $payment->user->cardLabel() }})</button></form>
        @endif
        <button type="button" class="btn btn--ghost btn--block" data-cash="/admin/pagos/{{ $payment->id }}/pagado" data-cash-amount="{{ money($payment->amount_cents) }}" data-cash-email="{{ $payment->user->email }}">@icon('euro') Registrar pago en mano</button>
        <form method="post" action="/admin/pagos/{{ $payment->id }}/reenviar" data-confirm-title="¿Enviar el enlace de pago?" data-confirm="Le llegará a {{ $payment->user->email }} un email con el botón para pagar {{ money($payment->amount_cents) }} con tarjeta." data-confirm-ok="Enviar email" data-confirm-tone="neutral">@csrf<button class="btn btn--ghost btn--block" type="submit">@icon('mail') Enviar enlace de pago por email</button></form>
        <button type="button" class="btn btn--ghost btn--block" data-copy="{{ $payment->payUrl() }}">@icon('copy') Copiar enlace de pago</button>
        @if ($payment->status === 'failed')
          <form method="post" action="/admin/pagos/{{ $payment->id }}/pendiente" data-confirm-title="¿Dejar pendiente de pago?" data-confirm="Dejará de reintentarse con la tarjeta." data-confirm-ok="Dejar pendiente" data-confirm-tone="neutral">@csrf<button class="btn btn--ghost btn--block" type="submit">@icon('clock') Dejar pendiente de pago</button></form>
        @endif
        <form method="post" action="/admin/pagos/{{ $payment->id }}/anular" data-confirm-title="¿Anular este cobro?" data-confirm="No se cobrará. Si te equivocas, puedes reabrirlo desde la Papelera." data-confirm-ok="Anular cobro">@csrf<button class="link link--danger" type="submit">Anular cobro</button></form>
      </div>
      <p class="small muted mt-s">«En mano» es efectivo, Bizum, transferencia o datáfono: indicas el día y si se envía el recibo.</p>
    @elseif ($payment->refundable() > 0)
      <a class="btn btn--danger" href="/admin/pagos/{{ $payment->id }}/devolver">@icon('undo') Devolver…</a>
      <p class="small muted mt-s">Puedes devolver todo o una parte. Te pediremos confirmar tu identidad.</p>
    @else
      <p class="muted">Sin acciones disponibles.</p>
    @endif
  </section>
</div>
@include('admin.payments._cash')
@if ($payment->isOpen())
<dialog class="sheet sheet--sm" id="dlg-line" aria-labelledby="line-title" @if (old('_dlg') === 'line') data-autoopen @endif>
  <header class="sheet__head">
    <div><p class="sheet__eyebrow">Cobro pendiente · {{ money($payment->amount_cents) }}</p><h2 class="h3" id="line-title">Añadir concepto</h2></div>
    <button type="button" class="sheet__x" data-close aria-label="Cerrar">×</button>
  </header>
  <p class="small muted">Se suma a este cobro y sale en el recibo. No se envía ningún email: el enlace de pago que ya tenga la familia sigue valiendo y cobrará el importe nuevo.</p>
  <form method="post" action="/admin/pagos/{{ $payment->id }}/lineas">
    @csrf<input type="hidden" name="_dlg" value="line"><input type="hidden" name="kind" value="extra">
    @php $who = $payment->items->map->student->filter()->unique('id'); @endphp
    @if ($who->count() === 1)<input type="hidden" name="student_id" value="{{ $who->first()->id }}">
    @elseif ($who->count() > 1)<label class="field"><span>De quién</span><select name="student_id">@foreach ($who as $st)<option value="{{ $st->id }}" @selected((int) old('student_id') === $st->id)>{{ $st->fullName() }}</option>@endforeach</select></label>@endif
    <label class="field"><span>Concepto <small>lo verá la familia</small></span><input type="text" name="concept" value="{{ old('concept') }}" required minlength="2" maxlength="120" placeholder="p. ej. Camiseta de la escuela"></label>
    <label class="field"><span>Importe (€)</span><input type="text" inputmode="decimal" name="amount" value="{{ old('amount') }}" required pattern="\d+([.,]\d{1,2})?" placeholder="0,00" title="Un número, por ejemplo 15 o 12,50"></label>
    <div class="sheet__actions mt-s">
      <button type="button" class="btn btn--ghost" data-close>Cancelar</button>
      <button type="submit" class="btn">@icon('plus') Añadir al cobro</button>
    </div>
  </form>
</dialog>
@endif
@endsection
