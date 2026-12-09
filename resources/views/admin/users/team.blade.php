@extends('layouts.admin')

@section('content')
<div class="adm__head"><h1 class="h1">Equipo</h1></div>
<div class="adm__grid">
  <section class="card">
    <h2 class="h3">Monitores y administradores</h2>
    <div class="tablewrap"><table class="table">
      <thead><tr><th>Persona</th><th>Clases</th><th>Rol</th></tr></thead>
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
                <select name="role" data-autosubmit>@foreach (\App\Models\User::ROLES as $k => $v)<option value="{{ $k }}" @selected($m->role === $k)>{{ $k === 'member' ? 'Quitar del equipo' : $v }}</option>@endforeach</select>
              </form>
              @endif
            </td>
          </tr>
        @empty
          <tr><td colspan="3" class="muted">Todavía no hay nadie en el equipo.</td></tr>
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
      <button class="btn btn--sm" type="submit">Añadir</button>
    </form>
    <p class="small muted mt-s">Los monitores entran en <strong>{{ url('/monitor') }}</strong> con su email y pueden instalarla como app en el móvil.</p>
  </section>
</div>
@endsection
