@extends('layouts.admin')

@section('content')
<div class="adm__head"><h1 class="h1">Tarifas y condiciones</h1></div>

<section class="card tcard">
  <div class="tcard__main">
    <h2 class="h3">Condiciones de la escuela</h2>
    <p class="small muted">El PDF que cada familia tiene que abrir y aceptar: en la inscripción online, antes de pagar el enlace que le llega por email y, si no lo ha hecho, al entrar en la app. No se puede marcar la casilla sin abrirlo antes.</p>
    @if ($terms)
      <div class="tcard__file">
        <span class="tcard__ico" aria-hidden="true">PDF</span>
        <div><strong>{{ $terms['name'] }}</strong><small>Subido el {{ \Illuminate\Support\Carbon::parse($terms['uploaded_at'])->format('d/m/Y H:i') }}@if ($termsPending) · {{ $termsPending }} {{ $termsPending === 1 ? 'cuenta activa aún no las ha' : 'cuentas activas aún no las han' }} aceptado @else · Aceptadas por todas las cuentas activas @endif</small></div>
        <a class="btn btn--ghost btn--sm" href="/condiciones" target="_blank" rel="noopener">@icon('eye') Ver</a>
      </div>
    @else
      <p class="tcard__empty">Todavía no has subido las condiciones. Mientras tanto, en la inscripción online se enlaza el aviso legal de la web y en la app no se piden.</p>
    @endif
  </div>
  <form method="post" action="/admin/ajustes/condiciones" enctype="multipart/form-data" class="tcard__form">
    @csrf
    <label class="imp__drop">
      <span class="imp__drop-t">{{ $terms ? 'Subir una versión nueva' : 'Elige el PDF de las condiciones' }}</span>
      <span class="small muted">PDF de hasta 10 MB</span>
      <input type="file" name="file" accept="application/pdf,.pdf" required>
    </label>
    @if ($terms)
      <label class="switch"><input type="checkbox" name="reaccept" value="1" checked> Pedir que todas las familias las vuelvan a aceptar</label>
      <p class="small muted">Desmárcalo si solo corriges una errata.</p>
    @endif
    <button class="btn btn--sm mt-s" type="submit">@icon('upload') Subir PDF</button>
  </form>
</section>

<section class="card">
  <h2 class="h3">Tarifas</h2>
    <p class="small muted">Importe de cada periodo. Se aplican a las nuevas inscripciones; los alumnos actuales mantienen su cuota (puedes cambiarla en su ficha). Los descuentos se restan de esta tarifa. Matrícula: {{ money(config('school.enrollment_fee_cents')) }}.</p>
    <form method="post" action="/admin/ajustes/tarifas">
      @csrf
      @foreach (config('school.modalities') as $mk => $mv)
        <h3 class="h3 mt-s">{{ $mv }}</h3>
        <div class="tablewrap"><table class="table pricegrid">
          <thead><tr><th></th>@foreach (config('school.period_labels') as $pk => $pv)<th>{{ $pv }}</th>@endforeach</tr></thead>
          <tbody>
            @foreach ([1, 2] as $w)
              <tr><th>{{ $w }} {{ $w === 1 ? 'clase' : 'clases' }}/sem.</th>
                @foreach (config('school.period_labels') as $pk => $pv)
                  <td><span class="money-in"><input type="number" step="0.01" min="0" name="price[{{ $mk }}][{{ $w }}][{{ $pk }}]" value="{{ isset($prices[$mk][$w][$pk]) ? number_format($prices[$mk][$w][$pk] / 100, 2, '.', '') : '' }}" aria-label="{{ $w }} {{ $w === 1 ? 'clase' : 'clases' }}/sem. · {{ config('school.period_labels')[$pk] }}"><i>€</i></span></td>
                @endforeach
              </tr>
            @endforeach
          </tbody>
        </table></div>
      @endforeach
      <button class="btn btn--sm mt-s" type="submit">@icon('check') Guardar tarifas</button>
    </form>
  </section>

<section class="card crud">
  <div class="crud__head">
    <div><h2 class="h3">Descuentos <span class="tag">{{ $discounts->count() }}</span></h2><p class="small muted">En euros o en porcentaje, para todas las cuotas o solo para el próximo cobro. Con código, la familia lo escribe al inscribirse o en Pagos, dentro de su app, hasta agotar sus usos; sin código, solo los asigna el equipo (en el alta, en la ficha o marcando varios en Alumnos).</p></div>
    <button type="button" class="btn btn--sm" data-dialog="dlg-add-discount">@icon('plus') Añadir descuento</button>
  </div>
  <div class="tablewrap"><table class="table">
    <thead><tr><th>Nombre</th><th>Descuento</th><th>Se aplica a</th><th>Quién puede usarlo</th><th>Lo tienen ahora</th><th></th></tr></thead>
    <tbody>
      @forelse ($discounts as $d)
        <tr>
          <td><strong>{{ $d->name }}</strong></td>
          <td class="t-nowrap">{{ $d->valueLabel() }}</td>
          <td><span class="tag {{ $d->isOnce() ? 'tag--trial' : '' }}">{{ \App\Models\Discount::DURATIONS[$d->duration] ?? $d->duration }}</span></td>
          <td>@if ($d->isManual())Lo asigna el equipo<small>{{ $d->usesLabel() }}</small>@else<code class="codechip">{{ $d->code }}</code><small>{{ $d->usesLabel() }}@if ($d->isSpent()) · <span class="t-ko">agotado</span>@endif</small>@endif</td>
          <td>@if ($d->subscriptions_count)<a href="/admin/alumnos?estado=todos&descuento={{ $d->id }}">{{ $d->subscriptions_count }} {{ $d->subscriptions_count === 1 ? 'alumno' : 'alumnos' }}</a>@else<span class="muted">{{ $d->isUsed() ? 'Nadie ahora' : 'Sin usar' }}</span>@endif</td>
          <td class="t-right crud__act">
            <button type="button" class="btn btn--sm btn--ghost" data-dialog="dlg-discount-{{ $d->id }}">@icon('pencil') Editar</button>
            @if ($d->subscriptions_count)
              <button type="button" class="btn btn--sm btn--ghost btn--danger" data-dialog="dlg-discount-del-{{ $d->id }}">@icon('trash') Eliminar</button>
            @else
              <form method="post" action="/admin/ajustes/descuentos/{{ $d->id }}/eliminar" data-confirm-title="¿Eliminar el descuento «{{ $d->name }}»?" data-confirm="Nadie lo tiene ahora. Ya no se podrá elegir y va a la Papelera, de donde se puede recuperar." data-confirm-ok="Eliminar descuento">@csrf<button class="btn btn--sm btn--ghost btn--danger" type="submit">@icon('trash') Eliminar</button></form>
            @endif
          </td>
        </tr>
      @empty
        <tr><td colspan="6" class="muted">Todavía no hay descuentos. Crea, por ejemplo, «Hermanos» con un 10 % recurrente o «Bienvenida» con 10 € de una sola vez.</td></tr>
      @endforelse
    </tbody>
  </table></div>
  <p class="crud__note">Lo que descuenta un descuento ya usado no se cambia, para que lo cobrado y lo acordado sigan igual: crea otro y elimina el antiguo. El código y los usos máximos sí se pueden cambiar siempre. Cada alumno cuenta como un uso, una sola vez.</p>
</section>

<section class="card crud">
  <div class="crud__head">
    <div><h2 class="h3">Niveles <span class="tag">{{ $levels->count() }}</span></h2><p class="small muted">Se eligen en cada alumno y en cada clase. El orden es el de las listas.</p></div>
    <button type="button" class="btn btn--sm" data-dialog="dlg-add-level">@icon('plus') Añadir nivel</button>
  </div>
  <div class="tablewrap"><table class="table">
    <thead><tr><th>Orden</th><th>Nombre</th><th>Alumnos</th><th>Clases</th><th></th></tr></thead>
    <tbody>
      @forelse ($levels as $l)
        <tr>
          <td class="muted">{{ $l->position }}</td>
          <td><strong>{{ $l->name }}</strong></td>
          <td>@if ($levelStudents[$l->id] ?? 0)<a href="/admin/alumnos?nivel={{ $l->id }}">{{ $levelStudents[$l->id] }}</a>@else<span class="muted">0</span>@endif</td>
          <td>@if ($levelGroups[$l->id] ?? 0){{ $levelGroups[$l->id] }}@else<span class="muted">0</span>@endif</td>
          <td class="t-right crud__act">
            <button type="button" class="btn btn--sm btn--ghost" data-dialog="dlg-level-{{ $l->id }}">@icon('pencil') Editar</button>
            <form method="post" action="/admin/ajustes/niveles/{{ $l->id }}/eliminar" data-confirm-title="¿Eliminar el nivel «{{ $l->name }}»?" data-confirm="Los alumnos y clases con este nivel lo conservan en su historial, pero no se podrá elegir para nuevas altas. Se puede recuperar desde la Papelera." data-confirm-ok="Eliminar nivel">@csrf<button class="btn btn--sm btn--ghost btn--danger" type="submit">@icon('trash') Eliminar</button></form>
          </td>
        </tr>
      @empty
        <tr><td colspan="5" class="muted">Todavía no hay niveles.</td></tr>
      @endforelse
    </tbody>
  </table></div>
</section>

@foreach (collect([null])->concat($discounts) as $d)
@php $lockedDisc = (bool) $d?->isUsed(); @endphp
<dialog class="sheet sheet--sm" id="{{ $d ? 'dlg-discount-'.$d->id : 'dlg-add-discount' }}" aria-labelledby="disc-{{ $d?->id ?? 'new' }}-title">
  <header class="sheet__head">
    <div><p class="sheet__eyebrow">Descuentos</p><h2 class="h3" id="disc-{{ $d?->id ?? 'new' }}-title">{{ $d ? 'Editar «'.$d->name.'»' : 'Añadir descuento' }}</h2></div>
    <button type="button" class="sheet__x" data-close aria-label="Cerrar">×</button>
  </header>
  <form method="post" action="/admin/ajustes/descuentos{{ $d ? '/'.$d->id : '' }}">
    @csrf
    @if ($lockedDisc)
      <p class="disclocked"><strong>{{ $d->label() }}</strong>, {{ $d->durationHint() }}.<small>Ya lo ha usado alguien: lo que descuenta no se cambia (para eso, crea otro y elimina este). Sí puedes cambiar quién puede usarlo.</small></p>
    @else
    <label class="field"><span>Nombre <small>como lo verá la familia en su recibo</small></span><input type="text" name="name" maxlength="60" value="{{ $d?->name }}" placeholder="p. ej. Hermanos" required></label>
    <div class="sf__grid">
      <label class="field"><span>Tipo</span><select name="type"><option value="percent" @selected(! $d || $d->percent !== null)>Porcentaje (%)</option><option value="amount" @selected($d && $d->percent === null)>Importe fijo (€)</option></select></label>
      <label class="field"><span>Cuánto se descuenta</span><input type="number" name="value" step="0.01" min="0.01" max="1000" value="{{ $d ? ($d->percent !== null ? $d->percent : number_format($d->amount_cents / 100, 2, '.', '')) : '' }}" placeholder="10" required></label>
    </div>
    <div class="field"><span>Se aplica a</span>
      <div class="paycards paycards--2">
        <label class="paycard"><input type="radio" name="duration" value="forever" @checked(! $d || ! $d->isOnce())><span><strong>Todas las cuotas</strong><small>Recurrente: se descuenta en cada cobro hasta que se lo quites (o hasta la fecha que pongas en su ficha).</small></span></label>
        <label class="paycard"><input type="radio" name="duration" value="once" @checked($d?->isOnce())><span><strong>Solo el próximo cobro</strong><small>Una sola vez: en el primer pago si se pone en el alta, o en la siguiente cuota. Después paga la tarifa normal.</small></span></label>
      </div>
    </div>
    @endif
    <div class="field discaccess"><span>Quién puede usarlo</span>
      <div class="paycards paycards--2">
        <label class="paycard"><input type="radio" name="access" value="code" @checked(! $d || ! $d->isManual())><span><strong>Quien tenga el código</strong><small>La familia lo escribe al inscribirse o en Pagos de su app. También se lo puedes poner tú.</small></span></label>
        <label class="paycard"><input type="radio" name="access" value="manual" @checked($d?->isManual())><span><strong>Solo a quien yo se lo asigne</strong><small>Sin código y sin límite de usos: se lo pones tú en el alta, en la ficha o a varios a la vez.</small></span></label>
      </div>
      <div class="discaccess__code">
        <div class="sf__grid">
          <label class="field"><span>Código <small>sin espacios</small></span><input type="text" name="code" maxlength="30" value="{{ $d?->code }}" placeholder="VERANO26" autocapitalize="characters" autocomplete="off" spellcheck="false" class="codeinput"></label>
          <label class="field"><span>Usos máximos <small>opcional</small></span><input type="number" name="max_uses" min="{{ max(1, (int) $d?->times_used) }}" max="100000" step="1" value="{{ $d?->max_uses }}" placeholder="Sin límite" inputmode="numeric"></label>
        </div>
        <p class="small muted">Cada alumno gasta un uso, una sola vez. Vacío: cualquiera que tenga el código. Con 1: un solo alumno, aunque sea recurrente.@if ($d?->isUsed()) Hasta ahora: {{ mb_strtolower($d->usesLabel()) }}.@endif</p>
      </div>
    </div>
    @unless ($lockedDisc)<p class="small muted">En cuanto lo use alguien ya no se podrá cambiar lo que descuenta.</p>@endunless
    <div class="sheet__actions mt-s">
      <button class="btn btn--ghost" type="button" data-close>Cancelar</button>
      <button class="btn" type="submit">@icon($d ? 'check' : 'plus') {{ $d ? 'Guardar' : 'Añadir descuento' }}</button>
    </div>
  </form>
</dialog>
@endforeach

@foreach ($discounts->filter->subscriptions_count as $d)
@php $n = $d->subscriptions_count; @endphp
<dialog class="sheet sheet--sm" id="dlg-discount-del-{{ $d->id }}" aria-labelledby="disc-del-{{ $d->id }}-title">
  <header class="sheet__head">
    <div><p class="sheet__eyebrow">Descuentos</p><h2 class="h3" id="disc-del-{{ $d->id }}-title">Eliminar «{{ $d->name }}»</h2></div>
    <button type="button" class="sheet__x" data-close aria-label="Cerrar">×</button>
  </header>
  <form method="post" action="/admin/ajustes/descuentos/{{ $d->id }}/eliminar">
    @csrf
    <p>{{ $n === 1 ? 'Ahora mismo lo tiene 1 alumno' : 'Ahora mismo lo tienen '.$n.' alumnos' }} ({{ $d->valueLabel() }}). <a href="/admin/alumnos?estado=todos&descuento={{ $d->id }}">Ver {{ $n === 1 ? 'quién es' : 'quiénes son' }}</a>.</p>
    <div class="field mt-s"><span>¿Qué hacemos con {{ $n === 1 ? 'su cuota' : 'sus cuotas' }}?</span>
    <div class="paycards paycards--2">
      <label class="paycard"><input type="radio" name="holders" value="mantener" checked><span><strong>{{ $n === 1 ? 'Que lo conserve' : 'Que lo conserven' }}</strong><small>{{ $n === 1 ? 'Sigue' : 'Siguen' }} pagando con el descuento hasta que se lo quites a mano en su ficha.</small></span></label>
      <label class="paycard"><input type="radio" name="holders" value="quitar"><span><strong>Quitárselo ahora</strong><small>{{ $n === 1 ? 'Su cuota vuelve' : 'Sus cuotas vuelven' }} a la tarifa normal desde el próximo cobro. Lo ya cobrado no cambia.</small></span></label>
    </div>
    </div>
    <p class="small muted">En los dos casos deja de poder elegirse para nadie más y va a la Papelera. No se envía ningún email a las familias.</p>
    <div class="sheet__actions mt-s">
      <button class="btn btn--ghost" type="button" data-close>Cancelar</button>
      <button class="btn btn--danger" type="submit">@icon('trash') Eliminar descuento</button>
    </div>
  </form>
</dialog>
@endforeach

<dialog class="sheet sheet--sm" id="dlg-add-level" aria-labelledby="level-new-title">
  <header class="sheet__head">
    <div><p class="sheet__eyebrow">Niveles</p><h2 class="h3" id="level-new-title">Añadir nivel</h2></div>
    <button type="button" class="sheet__x" data-close aria-label="Cerrar">×</button>
  </header>
  <form method="post" action="/admin/ajustes/niveles">
    @csrf
    <label class="field"><span>Nombre</span><input type="text" name="new" maxlength="60" placeholder="p. ej. Competición" required></label>
    <p class="small muted">Se añade al final de la lista. Luego puedes cambiarle el orden.</p>
    <div class="sheet__actions mt-s">
      <button class="btn btn--ghost" type="button" data-close>Cancelar</button>
      <button class="btn" type="submit">@icon('plus') Añadir nivel</button>
    </div>
  </form>
</dialog>
@foreach ($levels as $l)
<dialog class="sheet sheet--sm" id="dlg-level-{{ $l->id }}" aria-labelledby="level-{{ $l->id }}-title">
  <header class="sheet__head">
    <div><p class="sheet__eyebrow">Niveles</p><h2 class="h3" id="level-{{ $l->id }}-title">Editar «{{ $l->name }}»</h2></div>
    <button type="button" class="sheet__x" data-close aria-label="Cerrar">×</button>
  </header>
  <form method="post" action="/admin/ajustes/niveles">
    @csrf
    <div class="sf__grid">
      <label class="field"><span>Nombre</span><input type="text" name="levels[{{ $l->id }}][name]" maxlength="60" value="{{ $l->name }}" required></label>
      <label class="field"><span>Orden <small>el menor va primero</small></span><input type="number" name="levels[{{ $l->id }}][position]" value="{{ $l->position }}" min="0" max="999"></label>
    </div>
    <p class="small muted">El nombre cambia en todos los alumnos y clases que lo tienen.</p>
    <div class="sheet__actions mt-s">
      <button class="btn btn--ghost" type="button" data-close>Cancelar</button>
      <button class="btn" type="submit">@icon('check') Guardar</button>
    </div>
  </form>
</dialog>
@endforeach
@endsection
