@extends('layouts.admin')

@php
$fixed = fn ($m) => $m->isSuperAdmin() || in_array($m->email, config('school.admins'), true);
$monitors = $team->filter(fn ($m) => $m->role === 'monitor' && ! $fixed($m))->values();
$admins = $team->filter(fn ($m) => $m->role === 'admin' || $fixed($m))->sortByDesc(fn ($m) => $m->isSuperAdmin())->values();
$sections = [
    'monitor' => ['Monitores', 'monitor', 'Entran en la app de monitores: ven sus clases y pasan lista.', $monitors, 'Todavía no hay monitores.'],
    'admin' => ['Administradores', 'administrador', 'Entran en este panel: alumnos, clases, cuotas y pagos.', $admins, 'Todavía no hay administradores.'],
];
@endphp

@section('content')
<div class="adm__head"><h1 class="h1">Equipo</h1></div>

@foreach ($sections as $role => [$title, $one, $help, $people, $empty])
<section class="card crud crud--team">
  <div class="crud__head">
    <div><h2 class="h3">{{ $title }} <span class="tag">{{ $people->count() }}</span></h2><p class="small muted">{{ $help }}</p></div>
    <button type="button" class="btn btn--sm" data-dialog="dlg-add-{{ $role }}">@icon('plus') Añadir {{ $one }}</button>
  </div>
  <div class="tablewrap"><table class="table">
    <thead><tr><th>Nombre</th><th>Email de acceso</th><th>Teléfono</th><th>{{ $role === 'monitor' ? 'Clases' : 'Tipo' }}</th><th>Último acceso</th><th></th></tr></thead>
    <tbody>
      @forelse ($people as $m)
        <tr>
          <td><strong>{{ $m->name ?: '—' }}</strong>@if ($m->id === auth()->id())<small>Eres tú</small>@endif</td>
          <td>{{ $m->email }}</td>
          <td>{{ $m->phone ?: '—' }}</td>
          <td>
            @if ($role === 'monitor')
              @if ($m->class_groups_count)<a href="/admin/clases">{{ $m->class_groups_count }} {{ $m->class_groups_count === 1 ? 'clase' : 'clases' }}</a>@else<span class="muted">Sin clases</span>@endif
            @elseif ($m->isSuperAdmin())<span class="tag tag--dark">Superadmin</span>
            @elseif ($fixed($m))<span class="tag">Fijo</span>
            @else Administrador @endif
          </td>
          <td>{{ $m->last_login_at ? fmt_date($m->last_login_at, true) : 'Todavía no ha entrado' }}</td>
          <td class="t-right crud__act">
            <button type="button" class="btn btn--sm btn--ghost" data-dialog="dlg-edit-{{ $m->id }}">@icon('pencil') Editar</button>
            @unless ($fixed($m) || $m->id === auth()->id())
              <form method="post" action="/admin/equipo/{{ $m->id }}/quitar" data-confirm-title="¿Quitar a {{ $m->displayName() }} del equipo?" data-confirm="{{ $m->class_groups_count ? 'Sus '.$m->class_groups_count.' clases se quedarán sin monitor. ' : '' }}Ya no podrá entrar {{ $role === 'monitor' ? 'en la app de monitores' : 'en el panel' }}. Su cuenta se conserva y puedes volver a añadirle cuando quieras." data-confirm-ok="Quitar del equipo">@csrf<button class="btn btn--sm btn--ghost btn--danger" type="submit">@icon('x') Quitar</button></form>
            @endunless
          </td>
        </tr>
      @empty
        <tr><td colspan="6" class="muted">{{ $empty }}</td></tr>
      @endforelse
    </tbody>
  </table></div>
  @if ($role === 'admin')
    <p class="small muted crud__foot">El superadmin y los administradores fijos (los del servidor) no se pueden quitar ni cambiar de rol desde aquí. Solo el superadmin ve Configuración y Actividad.</p>
  @endif
</section>

<dialog class="sheet sheet--sm" id="dlg-add-{{ $role }}" aria-labelledby="add-{{ $role }}-title">
  <header class="sheet__head">
    <div><p class="sheet__eyebrow">Equipo</p><h2 class="h3" id="add-{{ $role }}-title">Añadir {{ $one }}</h2></div>
    <button type="button" class="sheet__x" data-close aria-label="Cerrar">×</button>
  </header>
  <form method="post" action="/admin/equipo">
    @csrf
    <input type="hidden" name="role" value="{{ $role }}">
    <label class="field"><span>Nombre</span><input type="text" name="name" maxlength="120" required></label>
    <label class="field"><span>Email de acceso <small>con el que entrará</small></span><input type="email" name="email" maxlength="190" required></label>
    <label class="field"><span>Teléfono <small>opcional</small></span><input type="tel" name="phone" maxlength="30"></label>
    <p class="small muted">{{ $role === 'monitor' ? 'Entrará en '.url('/monitor') : 'Entrará en '.url('/admin') }} con su email y un código. Si ya tiene cuenta de familia, la conserva.</p>
    <div class="sheet__actions mt-s">
      <button class="btn btn--ghost" type="submit" name="notify" value="0">@icon('plus') Añadir</button>
      <button class="btn" type="submit" name="notify" value="1">@icon('mail') Añadir y avisar por email</button>
    </div>
  </form>
</dialog>

@foreach ($people as $m)
<dialog class="sheet sheet--sm" id="dlg-edit-{{ $m->id }}" aria-labelledby="edit-{{ $m->id }}-title">
  <header class="sheet__head">
    <div><p class="sheet__eyebrow">{{ $title }}</p><h2 class="h3" id="edit-{{ $m->id }}-title">{{ $m->displayName() }}</h2></div>
    <button type="button" class="sheet__x" data-close aria-label="Cerrar">×</button>
  </header>
  <form method="post" action="/admin/equipo/{{ $m->id }}">
    @csrf
    <label class="field"><span>Nombre</span><input type="text" name="name" value="{{ $m->name }}" maxlength="120" required></label>
    <label class="field"><span>Email de acceso</span><input type="email" name="email" value="{{ $m->email }}" maxlength="190" required @disabled($fixed($m))></label>
    <label class="field"><span>Teléfono <small>opcional</small></span><input type="tel" name="phone" value="{{ $m->phone }}" maxlength="30"></label>
    @if ($fixed($m))
      <p class="small muted">Es {{ $m->isSuperAdmin() ? 'el superadmin' : 'administrador fijo' }}: su email y su rol se cambian en el servidor.</p>
    @elseif ($m->id === auth()->id())
      <p class="small muted">No puedes cambiarte el rol a ti mismo.</p>
    @else
      <p class="field field--label"><span>Rol</span></p>
      <div class="radios"><label><input type="radio" name="role" value="monitor" @checked($m->role === 'monitor')><span>Monitor</span></label><label><input type="radio" name="role" value="admin" @checked($m->role === 'admin')><span>Administrador</span></label></div>
    @endif
    <div class="sheet__actions mt-s">
      <button type="button" class="btn btn--ghost" data-close>Cancelar</button>
      <button class="btn" type="submit">@icon('check') Guardar</button>
    </div>
  </form>
</dialog>
@endforeach
@endforeach

<section class="card access">
  <div class="access__head">
    <h2 class="h3">Enlaces de acceso</h2>
    <p class="small muted">Todos entran con su email y un código (o una passkey). En el móvil se pueden instalar como app.</p>
  </div>
  <ul class="access__list">
    @foreach ([['Monitores', 'Ver sus clases y pasar lista', '/monitor'], ['Administración', 'Este panel', '/admin'], ['Familias y alumnos', 'Clases, ausencias, recuperaciones y recibos', '/app'], ['Inscripción online', 'Para nuevas altas desde la web', '/inscripcion']] as [$who, $what, $p])
      <li>
        <div><strong>{{ $who }}</strong><small>{{ $what }}</small></div>
        <code>{{ url($p) }}</code>
        <button type="button" class="btn btn--ghost btn--sm" data-copy="{{ url($p) }}">@icon('copy') Copiar</button>
      </li>
    @endforeach
  </ul>
</section>
@endsection
