@extends('layouts.admin')

@section('content')
<div class="adm__head"><h1 class="h1">Actividad</h1></div>
<p class="small muted" style="margin:-8px 0 14px">Registro de accesos y acciones delicadas: quién, cuándo y desde qué IP. Solo lo ve el superadmin.</p>

<form class="filters" method="get">
  <select name="accion" data-autosubmit aria-label="Acción">
    <option value="">Todas las acciones</option>
    @foreach (\App\Models\AuditLog::ACTIONS as $k => $v)<option value="{{ $k }}" @selected(request('accion') === $k)>{{ $v }}</option>@endforeach
  </select>
</form>

<div class="card">
  <div class="tablewrap"><table class="table">
    <thead><tr><th>Cuándo</th><th>Quién</th><th>Acción</th><th>Sobre</th><th>Detalle</th><th>IP</th></tr></thead>
    <tbody>
      @forelse ($logs as $l)
        <tr>
          <td class="nowrap">{{ $l->created_at?->format('d/m/Y H:i') }}</td>
          <td>{{ $l->user?->displayName() ?? 'Sistema' }}@if ($l->user && $l->user->displayName() !== $l->user->email)<small>{{ $l->user->email }}</small>@endif</td>
          <td class="nowrap">{{ $l->label() }}</td>
          <td>{{ $l->subject }}</td>
          <td>{{ \Illuminate\Support\Str::limit($l->details, 120) }}</td>
          <td class="nowrap"><small>{{ $l->ip }}</small></td>
        </tr>
      @empty
        <tr><td colspan="6" class="muted">Todavía no hay actividad.</td></tr>
      @endforelse
    </tbody>
  </table></div>
  {{ $logs->links('partials.pager') }}
</div>
@endsection
