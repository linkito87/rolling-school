@extends('layouts.admin')

@section('content')
<a class="back" href="/admin/alumnos/importar">← Subir otro Excel</a>
<div class="adm__head"><h1 class="h1">Revisar importación</h1></div>

<ol class="imp__steps">
  <li class="is-done"><b>1</b> Subir el Excel</li>
  <li class="is-on"><b>2</b> Revisar</li>
  <li><b>3</b> Importar</li>
</ol>

@php($bad = count($rows) - $ok)
<section class="card imp__sum">
  <div>
    <p class="small muted">{{ $file }}</p>
    <p class="imp__big"><strong>{{ $ok }}</strong> {{ $ok === 1 ? 'alumno listo' : 'alumnos listos' }} para importar
      @if ($bad)· <span class="imp__bad">{{ $bad }} con errores</span>, no se importarán @endif</p>
    <p class="small muted">No se enviará ningún email. Si alguno ya existe en su cuenta, se salta.</p>
  </div>
  @if ($ok)
  <form method="post" action="/admin/alumnos/importar/confirmar" data-confirm="Se crearán {{ $ok }} {{ $ok === 1 ? 'alumno' : 'alumnos' }} con sus cuentas y suscripciones. No se avisa a nadie." data-confirm-title="¿Importar ahora?" data-confirm-ok="Importar" data-confirm-tone="neutral">
    @csrf
    <input type="hidden" name="id" value="{{ $id }}">
    <button class="btn">@icon('upload') Importar {{ $ok }}</button>
  </form>
  @endif
</section>

<div class="card">
  <div class="tablewrap">
    <table class="table">
      <thead><tr><th>Fila</th><th>Alumno</th><th>Cuenta</th><th>Estado</th><th>Cuota</th><th>Próximo cobro</th><th>Nivel</th><th>Contacto</th></tr></thead>
      <tbody>
      @foreach ($rows as $r)
        @php($d = $r['data'])
        <tr class="{{ $r['errors'] ? 'imp__row--bad' : '' }}">
          <td class="num">{{ $r['line'] }}</td>
          <td><strong>{{ trim(($d['first_name'] ?? '').' '.($d['last_name'] ?? '')) ?: '—' }}</strong>
            <small>{{ modality_label($d['modality'] ?? '') }}@if (! empty($d['birthdate'])) · {{ \Illuminate\Support\Carbon::parse($d['birthdate'])->format('d/m/Y') }}@endif</small>
            @foreach ($r['errors'] as $e)<small class="imp__err">{{ $e }}</small>@endforeach
          </td>
          <td>{{ $d['email'] ?? '' }}@if (! empty($d['phone']))<small>{{ $d['phone'] }}</small>@endif</td>
          <td>{{ ($d['status'] ?? '') === 'active' ? 'Activo' : 'Baja' }}</td>
          <td class="num">@if (($d['status'] ?? '') === 'active'){{ isset($d['amount_cents']) ? money($d['amount_cents']) : 'Tarifa' }}<small>{{ ucfirst($d['period'] ?? '') }}</small>@else — @endif</td>
          <td>@if (! empty($d['next_charge_on'])){{ \Illuminate\Support\Carbon::parse($d['next_charge_on'])->format('d/m/Y') }}@elseif (! empty($d['ends_on']))Termina {{ \Illuminate\Support\Carbon::parse($d['ends_on'])->format('d/m/Y') }}@else — @endif</td>
          <td>{{ $d['level_name'] ?? '' }}</td>
          <td>{{ trim(($d['contact_first_name'] ?? '').' '.($d['contact_last_name'] ?? '')) }}@if (! empty($d['contact_phone']))<small>{{ $d['contact_phone'] }}</small>@endif</td>
        </tr>
      @endforeach
      </tbody>
    </table>
  </div>
</div>
@endsection
