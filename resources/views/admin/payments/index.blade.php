@extends('layouts.admin', ['scripts' => ['bulk.js', 'charge.js']])

@section('content')
<div class="adm__head">
  <h1 class="h1">Pagos</h1>
  <div class="actions">
    <a class="btn btn--ghost" href="/admin/pagos?{{ http_build_query(array_merge(request()->except('page'), ['export' => 'xlsx'])) }}">@icon('download') Excel de pagos</a>
    <button type="button" class="btn" data-dialog="dlg-charge">@icon('plus') Nuevo cobro</button>
  </div>
</div>

<form class="filters" method="get">
  <input type="search" name="q" value="{{ request('q') }}" placeholder="Nº de recibo, cuenta…">
  <select name="estado" data-autosubmit><option value="">Todos los estados</option>@foreach (\App\Models\Payment::STATUSES as $k => $v)<option value="{{ $k }}" @selected(request('estado') === $k)>{{ $v }}</option>@endforeach</select>
  <select name="tipo" data-autosubmit><option value="">Todos los tipos</option>@foreach (\App\Models\Payment::KINDS as $k => $v)<option value="{{ $k }}" @selected(request('tipo') === $k)>{{ $v }}</option>@endforeach</select>
  <label class="filters__date">Mes <input type="month" name="mes" value="{{ request('mes') }}" data-autosubmit></label>
  <div class="filters__end"><button class="btn" type="submit">@icon('search') Buscar</button></div>
</form>

<div class="card">
  <div class="tablewrap">
    <table class="table">
      <thead><tr><th>Fecha</th><th>Cuenta</th><th>Concepto</th><th>Tipo</th><th>Estado</th><th class="num">Importe</th></tr></thead>
      <tbody>
        @forelse ($payments as $p)
          <tr>
            <td class="nowrap">{{ fmt_date($p->paid_at ?? $p->created_at) }}<small>{{ $p->number }}</small></td>
            <td><a href="/admin/titulares/{{ $p->user_id }}">{{ $p->user->displayName() }}</a><small>{{ $p->user->email }}</small></td>
            <td><a href="/admin/pagos/{{ $p->id }}">{{ \Illuminate\Support\Str::limit($p->summary(), 70) }}</a>@if ($p->failure_message && $p->status === 'failed')<small>{{ $p->failure_message }}</small>@endif</td>
            <td>{{ \App\Models\Payment::KINDS[$p->kind] ?? $p->kind }}</td>
            <td><span class="tag tag--{{ $p->status }}">{{ $p->statusLabel() }}</span></td>
            <td class="num"><strong>{{ money($p->amount_cents) }}</strong></td>
          </tr>
        @empty
          <tr><td colspan="6" class="muted">No hay pagos.</td></tr>
        @endforelse
      </tbody>
      @if ($payments->count())
      <tfoot><tr><td colspan="5" class="muted">Cobrado en esta página</td><td class="num"><strong>{{ money($sum) }}</strong></td></tr></tfoot>
      @endif
    </table>
  </div>
  {{ $payments->links('partials.pager') }}
</div>
@include('admin.payments._new', ['students' => $students])
@endsection
