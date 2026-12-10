@extends('layouts.admin')

@section('content')
<div class="adm__head"><h1 class="h1">Equipo</h1></div>

<section class="card access">
  <div class="access__head">
    <h2 class="h3">Enlaces de acceso</h2>
    <p class="small muted">Todos entran con su email y un código (o una passkey). En el móvil se pueden instalar como app.</p>
  </div>
  <ul class="access__list">
    @foreach ([['Monitores', 'Pasar lista y ver sus clases', '/monitor'], ['Familias y alumnos', 'Clases, ausencias, recuperaciones y recibos', '/app'], ['Administración', 'Este panel', '/admin'], ['Inscripción online', 'Para nuevas altas desde la web', '/inscripcion']] as [$who, $what, $p])
      <li>
        <div><strong>{{ $who }}</strong><small>{{ $what }}</small></div>
        <code>{{ url($p) }}</code>
        <button type="button" class="btn btn--ghost btn--sm" data-copy="{{ url($p) }}">Copiar</button>
      </li>
    @endforeach
  </ul>
</section>

<div class="adm__grid">
  <section class="card">
    <h2 class="h3">Monitores y administradores</h2>
    <div class="tablewrap"><table class="table">
      <thead><tr><th>Persona</th><th>Clases</th><th>Rol</th><th></th></tr></thead>
      <tbody>
        @forelse ($team as $m)
          <tr>
            <td><strong>{{ $m->displayName() }}</strong><small>{{ $m->email }}</small></td>
            <td>{{ $m->class_groups_count }}</td>
            <td>
              @if ($m->isSuperAdmin() || in_array($m->email, config('school.admins'), true))
                <span class="tag tag--dark">{{ $m->roleLabel() }}</span>
              @else
              <form method="post" action="/admin/equipo/{{ $m->id }}/rol" class="inline-form">@csrf
                <select name="role" data-autosubmit aria-label="Rol">@foreach (['monitor' => 'Monitor', 'admin' => 'Administrador'] as $k => $v)<option value="{{ $k }}" @selected($m->role === $k)>{{ $v }}</option>@endforeach</select>
              </form>
              @endif
            </td>
            <td class="t-right">
              @unless ($m->isSuperAdmin() || in_array($m->email, config('school.admins'), true) || $m->id === auth()->id())
                <form method="post" action="/admin/equipo/{{ $m->id }}/quitar" data-confirm-title="¿Quitar a {{ $m->displayName() }} del equipo?" data-confirm="{{ $m->class_groups_count ? 'Sus '.$m->class_groups_count.' clases se quedarán sin monitor. ' : '' }}Ya no podrá entrar al panel ni pasar lista. Puedes volver a añadirle cuando quieras." data-confirm-ok="Quitar del equipo">@csrf<button class="link link--danger" type="submit">Quitar</button></form>
              @endunless
            </td>
          </tr>
        @empty
          <tr><td colspan="4" class="muted">Todavía no hay nadie en el equipo.</td></tr>
        @endforelse
      </tbody>
    </table></div>
    <p class="small muted mt-s">El superadmin y los emails de ADMIN_EMAILS (en el .env del servidor) son siempre administradores y no se pueden quitar desde aquí. Solo el superadmin puede cambiar la configuración.</p>
  </section>
  <section class="card">
    <h2 class="h3">Añadir al equipo</h2>
    <form method="post" action="/admin/equipo">
      @csrf
      <label class="field"><span>Email</span><input type="email" name="email" required></label>
      <label class="field"><span>Nombre</span><input type="text" name="name" maxlength="120"></label>
      <div class="radios"><label><input type="radio" name="role" value="monitor" checked><span>Monitor</span></label><label><input type="radio" name="role" value="admin"><span>Administrador</span></label></div>
      <div class="sf__save">
        <button class="btn btn--sm btn--ghost" type="submit" name="notify" value="0">Añadir</button>
        <button class="btn btn--sm" type="submit" name="notify" value="1">Añadir y enviarle el acceso por email</button>
      </div>
    </form>
  </section>
</div>
@endsection
