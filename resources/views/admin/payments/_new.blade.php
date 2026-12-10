{{-- Diálogo «Nuevo cobro»: algo aparte de la cuota. Con $student (ficha del alumno) o eligiéndolo de $students (Pagos). --}}
@php $fixed = $student ?? null; $acc = $fixed?->guardian; $how = old('how', 'link'); @endphp
<dialog class="sheet {{ $fixed ? 'sheet--sm' : '' }}" id="dlg-charge" aria-labelledby="charge-title" @if (old('_dlg') === 'charge') data-autoopen @endif>
  <header class="sheet__head">
    <div><p class="sheet__eyebrow">{{ $fixed ? $fixed->fullName() : 'Cobro aparte de la cuota' }}</p><h2 class="h3" id="charge-title">Nuevo cobro</h2></div>
    <button type="button" class="sheet__x" data-close aria-label="Cerrar">×</button>
  </header>
  <p class="small muted">Para cobrar algo aparte de la cuota: una cuota atrasada, material, una salida… La cuota de siempre no cambia.</p>
  <form method="post" action="/admin/pagos" data-charge>
    @csrf<input type="hidden" name="_dlg" value="charge">
    @if ($fixed)
      <input type="hidden" name="student_id" value="{{ $fixed->id }}">
    @else
      <div class="field"><span>A quién</span>
        <input type="search" class="picklist__q" placeholder="Buscar por nombre o email…" data-filter="#pick-charge" aria-label="Buscar alumno" autocomplete="off">
        <div class="picklist picklist--short" id="pick-charge">
          @foreach ($students as $c)
            <label><input type="radio" name="student_id" value="{{ $c->id }}" required @checked((int) old('student_id') === $c->id) data-email="{{ $c->guardian->email }}" data-card="{{ $c->guardian->hasCard() ? $c->guardian->cardLabel() : '' }}">
              <span><strong>{{ $c->fullName() }}</strong><small>{{ $c->guardian->email }} · {{ $c->guardian->hasCard() ? 'tarjeta '.$c->guardian->cardLabel() : 'sin tarjeta guardada' }}</small></span>
              @if ($c->status !== 'active')<span class="tag tag--{{ $c->status }} tag--xs">{{ $c->statusLabel() }}</span>@endif
            </label>
          @endforeach
        </div>
        <p class="muted small" data-filter-empty hidden>Ningún alumno con ese nombre.</p>
      </div>
    @endif
    <div class="chargerow">
      <label class="field"><span>Concepto <small>lo verá la familia</small></span><input type="text" name="concept" value="{{ old('concept') }}" required minlength="2" maxlength="120" placeholder="p. ej. Cuota de noviembre"></label>
      <label class="field"><span>Importe (€)</span><input type="text" inputmode="decimal" name="amount" value="{{ old('amount') }}" required pattern="\d+([.,]\d{1,2})?" placeholder="0,00" title="Un número, por ejemplo 15 o 12,50"></label>
    </div>
    <div class="field"><span>Cómo se cobra</span>
      <div class="paycards paycards--2">
        <label class="paycard"><input type="radio" name="how" value="link" @checked($how === 'link') data-charge-ok="Crear y enviar el enlace"><span><strong>Enviar el enlace de pago por email</strong><small>Le llega <span data-charge-out="to">{{ $acc ? 'a '.$acc->email : 'a su email de acceso' }}</span> un botón para pagar con tarjeta. Queda pendiente hasta que pague.</small></span></label>
        <label class="paycard" data-charge-card @if ($fixed && ! $acc->hasCard()) hidden @endif><input type="radio" name="how" value="card" @checked($how === 'card') @disabled($fixed && ! $acc->hasCard()) data-charge-ok="Cobrar ahora"><span><strong>Cobrar ahora en su tarjeta <span data-charge-out="card">{{ $acc?->hasCard() ? $acc->cardLabel() : '' }}</span></strong><small>Se cobra al crear el cobro y le llega el recibo por email. Si el banco lo rechaza, le llega el enlace para pagar con otra tarjeta.</small></span></label>
        <label class="paycard"><input type="radio" name="how" value="wait" @checked($how === 'wait') data-charge-ok="Crear cobro"><span><strong>Dejar pendiente, sin avisar</strong><small>No se envía ningún email. Para cobrarlo en mano (efectivo, Bizum, transferencia…) y registrarlo después; la familia también lo ve en su app y puede pagarlo ahí.</small></span></label>
      </div>
      <p class="small muted" data-charge-nocard @if (! $fixed || $acc->hasCard()) hidden @endif>Esta cuenta no tiene tarjeta guardada: no se le puede cobrar ahora.</p>
    </div>
    <div class="sheet__actions mt-s">
      <button type="button" class="btn btn--ghost" data-close>Cancelar</button>
      <button type="submit" class="btn">@icon('euro') <span data-charge-out="ok">{{ ['link' => 'Crear y enviar el enlace', 'card' => 'Cobrar ahora', 'wait' => 'Crear cobro'][$how] ?? 'Crear cobro' }}</span></button>
    </div>
  </form>
</dialog>
