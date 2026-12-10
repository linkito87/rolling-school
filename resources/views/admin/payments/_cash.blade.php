{{-- Diálogo «Registrar pago en mano». Lo abren los botones con data-cash="{url}" data-cash-amount data-cash-email. --}}
<dialog class="sheet sheet--sm" id="dlg-cash" aria-labelledby="cash-title">
  <header class="sheet__head">
    <div><p class="sheet__eyebrow">Pago en mano</p><h2 class="h3" id="cash-title">Registrar <span data-cash-out="amount"></span></h2></div>
    <button type="button" class="sheet__x" data-close aria-label="Cerrar">×</button>
  </header>
  <form method="post" data-cash-form>
    @csrf
    <div class="cols">
      <label class="field"><span>Cómo ha pagado</span><select name="method">@foreach (\App\Services\Billing::MANUAL_METHODS as $m)<option value="{{ $m }}">{{ ucfirst($m) }}</option>@endforeach</select></label>
      <label class="field"><span>Fecha de pago</span><input type="date" name="paid_on" value="{{ today()->toDateString() }}" max="{{ today()->toDateString() }}" required></label>
    </div>
    <label class="switch"><input type="checkbox" name="receipt" value="1" checked> Enviar el recibo a <strong data-cash-out="email"></strong></label>
    <div class="sheet__actions mt-s">
      <button type="button" class="btn btn--ghost" data-close>Cancelar</button>
      <button type="submit" class="btn">@icon('check') Marcar como cobrado</button>
    </div>
  </form>
</dialog>
