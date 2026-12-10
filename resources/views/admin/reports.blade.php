@extends('layouts.admin')

@php
$qs = http_build_query(array_filter(['anio' => $year, 'periodo' => $period], fn ($v) => $v !== ''));
$monthNames = collect(range(1, 12))->mapWithKeys(fn ($m) => [sprintf('%02d', $m) => ucfirst(\Illuminate\Support\Carbon::create($year, $m, 1)->translatedFormat('F'))]);
$tooMany = $totals['numbered'] > \App\Http\Controllers\Admin\ReportController::PDF_LIMIT;
@endphp

@section('content')
<div class="adm__head">
  <div><p class="eyebrow">Informes</p><h1 class="h1">Ingresos · {{ $label }}</h1></div>
  <div class="actions">
    <a class="btn btn--ghost" href="/admin/informes?{{ $qs }}&export=xlsx">@icon('download') Excel del periodo</a>
    @if ($totals['numbered'] && ! $tooMany)
      <a class="btn" href="/admin/informes/recibos.pdf?{{ $qs }}">@icon('download') Todos los recibos en PDF ({{ $totals['numbered'] }})</a>
    @else
      <span class="btn" aria-disabled="true" title="{{ $tooMany ? 'Demasiados recibos para un solo PDF: elige un trimestre o un mes.' : 'No hay recibos en este periodo.' }}">@icon('download') Todos los recibos en PDF</span>
    @endif
  </div>
</div>

@include('admin.partials.report-tabs')

<form class="filters" method="get">
  <select name="anio" data-autosubmit aria-label="Año">@foreach ($years as $y)<option value="{{ $y }}" @selected($y === $year)>{{ $y }}</option>@endforeach</select>
  <select name="periodo" data-autosubmit aria-label="Periodo">
    @foreach (\App\Http\Controllers\Admin\ReportController::PERIODS as $k => $v)<option value="{{ $k }}" @selected($period === $k)>{{ $v }}</option>@endforeach
    <optgroup label="Un mes">@foreach ($monthNames as $k => $v)<option value="{{ $k }}" @selected($period === $k)>{{ $v }}</option>@endforeach</optgroup>
  </select>
  <span class="small muted">Del {{ fmt_date($from) }} al {{ fmt_date($to) }}, por fecha de pago. Es lo que le pasas a la gestoría.</span>
  <div class="filters__end"><button class="btn" type="submit">@icon('eye') Ver</button></div>
</form>

<dl class="sf__facts">
  <div><dt>Cobrado</dt><dd>{{ money($totals['collected']) }} <small>{{ $totals['count'] }} {{ $totals['count'] === 1 ? 'pago' : 'pagos' }}</small></dd></div>
  <div><dt>Devuelto</dt><dd>{{ money($totals['refunded']) }} <small>{{ $refunds->count() }} {{ $refunds->count() === 1 ? 'devolución' : 'devoluciones' }}</small></dd></div>
  <div><dt>Neto</dt><dd>{{ money($totals['net']) }} <small>cobrado menos devuelto</small></dd></div>
  <div><dt>Recibos</dt><dd>{{ $totals['numbered'] }} <small>{{ $tooMany ? 'demasiados para un PDF: elige menos meses' : 'numerados, en un PDF' }}</small></dd></div>
</dl>

<section class="card crud">
  <div class="crud__head">
    <div><h2 class="h3">Por mes y forma de pago</h2><p class="small muted">Cada pago cuenta en el mes en que se cobró; cada devolución, en el mes en que se devolvió.</p></div>
  </div>
  <div class="tablewrap"><table class="table">
    <thead><tr><th>Mes</th><th class="num">Pagos</th>@foreach ($methods as $m)<th class="num">{{ $m }}</th>@endforeach<th class="num">Cobrado</th><th class="num">Devuelto</th><th class="num">Neto</th></tr></thead>
    <tbody>
      @foreach ($months as $m)
        <tr class="{{ $m['count'] || $m['refunded'] ? '' : 'is-empty' }}">
          <td>@if ($m['count'])<a href="/admin/pagos?mes={{ $m['key'] }}&estado=paid">{{ $m['label'] }}</a>@else{{ $m['label'] }}@endif</td>
          <td class="num">{{ $m['count'] ?: '—' }}</td>
          @foreach ($methods as $name)<td class="num">{{ $m['by'][$name] ? money($m['by'][$name]) : '—' }}</td>@endforeach
          <td class="num">{{ $m['collected'] ? money($m['collected']) : '—' }}</td>
          <td class="num">{{ $m['refunded'] ? '−'.money($m['refunded']) : '—' }}</td>
          <td class="num"><strong>{{ $m['count'] || $m['refunded'] ? money($m['net']) : '—' }}</strong></td>
        </tr>
      @endforeach
    </tbody>
    <tfoot><tr><th>Total</th><th class="num">{{ $totals['count'] }}</th>@foreach ($methods as $name)<th class="num">{{ money(collect($months)->sum(fn ($m) => $m['by'][$name])) }}</th>@endforeach<th class="num">{{ money($totals['collected']) }}</th><th class="num">{{ $totals['refunded'] ? '−'.money($totals['refunded']) : '—' }}</th><th class="num">{{ money($totals['net']) }}</th></tr></tfoot>
  </table></div>
</section>

<div class="adm__grid adm__grid--half">
<section class="card crud">
  <div class="crud__head">
    <div><h2 class="h3">Por concepto</h2><p class="small muted">De lo cobrado en el periodo, antes de devoluciones.</p></div>
  </div>
  <div class="tablewrap"><table class="table">
    <thead><tr><th>Concepto</th><th class="num">Líneas</th><th class="num">Importe</th></tr></thead>
    <tbody>
      @forelse ($concepts as $c)
        <tr><td>{{ $c['label'] }}</td><td class="num">{{ $c['count'] }}</td><td class="num">{{ money($c['total']) }}</td></tr>
      @empty
        <tr><td colspan="3" class="muted">Sin cobros en este periodo.</td></tr>
      @endforelse
    </tbody>
  </table></div>
</section>

<section class="card crud">
  <div class="crud__head">
    <div><h2 class="h3">Devoluciones <span class="tag">{{ $refunds->count() }}</span></h2><p class="small muted">Hechas en el periodo, aunque el pago sea anterior.</p></div>
  </div>
  <div class="tablewrap"><table class="table">
    <thead><tr><th>Fecha</th><th>Cuenta</th><th class="num">Importe</th></tr></thead>
    <tbody>
      @forelse ($refunds as $p)
        <tr><td class="t-nowrap"><a href="/admin/pagos/{{ $p->id }}">{{ fmt_date($p->refunded_at) }}</a></td><td>{{ $p->user->displayName() }}<small>{{ $p->refund_reason }}</small></td><td class="num">−{{ money($p->refunded_cents) }}</td></tr>
      @empty
        <tr><td colspan="3" class="muted">Sin devoluciones en este periodo.</td></tr>
      @endforelse
    </tbody>
  </table></div>
</section>
</div>
@endsection
