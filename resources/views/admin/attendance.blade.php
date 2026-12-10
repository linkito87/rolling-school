@extends('layouts.admin')

@section('content')
<div class="adm__head">
  <div><p class="eyebrow">Informes</p><h1 class="h1">Asistencia · últimas {{ $weeks }} semanas</h1></div>
</div>

@include('admin.partials.report-tabs')

<form class="filters" method="get">
  <select name="semanas" data-autosubmit aria-label="Periodo">@foreach ([4, 8, 12] as $w)<option value="{{ $w }}" @selected($weeks === $w)>Últimas {{ $w }} semanas</option>@endforeach</select>
  <span class="small muted">Del {{ fmt_date($from) }} al {{ fmt_date($to) }}. Solo cuentan los días en que el monitor pasó lista: si no la pasó, no se sabe quién vino.</span>
  <div class="filters__end"><button class="btn" type="submit">@icon('eye') Ver</button></div>
</form>

<dl class="sf__facts">
  <div><dt>Asistencia media</dt><dd>{{ $totals['pct'] !== null ? $totals['pct'].' %' : '—' }} <small>de los alumnos fijos esperados</small></dd></div>
  <div><dt>Lista pasada</dt><dd>{{ $totals['rolled'] }} de {{ $totals['held'] }} <small>{{ $totals['held'] - $totals['rolled'] ? ($totals['held'] - $totals['rolled']).' clases sin pasar lista' : 'en todas las clases dadas' }}</small></dd></div>
  <div><dt>Faltas sin avisar</dt><dd>{{ $totals['missed'] }} <small>no vinieron y no avisaron</small></dd></div>
  <div><dt>Ausencias avisadas</dt><dd>{{ $totals['excused'] }} <small>avisaron desde la app; pueden recuperar</small></dd></div>
</dl>

<section class="card crud">
  <div class="crud__head">
    <div><h2 class="h3">Por clase</h2><p class="small muted">Qué parte de los alumnos fijos vino los días en que se pasó lista. Quien avisó de su ausencia no cuenta como falta.</p></div>
  </div>
  <div class="tablewrap"><table class="table">
    <thead><tr><th>Clase</th><th>Monitor</th><th>Lista pasada</th><th>Asistencia</th><th class="num">Faltas sin avisar</th><th class="num">Avisadas</th></tr></thead>
    <tbody>
      @forelse ($classes as $c)
        @php $g = $c['group']; @endphp
        <tr>
          <td class="t-name"><a href="/admin/clases/{{ $g->id }}"><strong>{{ DAY_NAMES[$g->weekday] }} {{ substr($g->starts_at, 0, 5) }}</strong></a><small>{{ modality_label($g->modality) }} · {{ $g->level?->name ?? 'Todos los niveles' }}</small></td>
          <td>{{ $g->monitor?->displayName() ?? 'Sin asignar' }}</td>
          <td class="t-nowrap">@if (! $c['held'])<span class="muted">Sin clases</span>@else{{ $c['rolled'] }} de {{ $c['held'] }}@if ($c['rolled'] < $c['held'])<small>{{ $c['held'] - $c['rolled'] }} sin pasar</small>@endif @endif</td>
          <td class="t-nowrap">@if ($c['pct'] === null)<span class="muted">Sin datos</span>@else<span class="meters__bar meters__bar--cell" role="img" aria-label="{{ $c['pct'] }} % de asistencia"><i style="width: {{ $c['pct'] }}%"></i></span><strong>{{ $c['pct'] }} %</strong> <span class="muted small">{{ $c['came'] }} de {{ $c['expected'] }}</span>@endif</td>
          <td class="num">{{ $c['missed'] ?: '—' }}</td>
          <td class="num">{{ $c['excused'] ?: '—' }}</td>
        </tr>
      @empty
        <tr><td colspan="6" class="muted">Todavía no hay clases activas.</td></tr>
      @endforelse
    </tbody>
  </table></div>
</section>

<div class="adm__grid adm__grid--half">
<section class="card crud">
  <div class="crud__head">
    <div><h2 class="h3">Faltan sin avisar <span class="tag">{{ $missing->count() }}</span></h2><p class="small muted">Alumnos fijos con {{ \App\Services\AttendanceStats::MISSES }} faltas o más sin avisar en este periodo. Quizá convenga llamarles.</p></div>
  </div>
  <div class="tablewrap"><table class="table">
    <thead><tr><th>Alumno</th><th class="num">Faltas</th><th>Última vez que vino</th></tr></thead>
    <tbody>
      @forelse ($missing as $p)
        <tr>
          <td class="t-name"><a href="/admin/alumnos/{{ $p['student']->id }}"><strong>{{ $p['student']->fullName() }}</strong></a><small>{{ DAY_SHORT[$p['group']->weekday] }} {{ substr($p['group']->starts_at, 0, 5) }} · {{ $p['student']->guardian?->phone ?: $p['student']->guardian?->email }}</small></td>
          <td class="num"><strong>{{ $p['missed'] }}</strong><small>de {{ $p['missed'] + $p['came'] }}</small></td>
          <td class="t-nowrap">{{ $p['last'] ? fmt_date($p['last']) : 'Nunca ha venido' }}</td>
        </tr>
      @empty
        <tr><td colspan="3" class="muted">Nadie ha faltado tanto sin avisar.</td></tr>
      @endforelse
    </tbody>
  </table></div>
</section>

<section class="card crud">
  <div class="crud__head">
    <div><h2 class="h3">Hace semanas que no vienen <span class="tag">{{ $away->count() }}</span></h2><p class="small muted">No han venido a ninguna clase en este periodo y llevan {{ \App\Services\AttendanceStats::AWAY_DAYS }} días o más sin venir, avisando o sin avisar. Siguen pagando su cuota.</p></div>
  </div>
  <div class="tablewrap"><table class="table">
    <thead><tr><th>Alumno</th><th>Última vez que vino</th><th class="num">Ausencias</th></tr></thead>
    <tbody>
      @forelse ($away as $p)
        <tr>
          <td class="t-name"><a href="/admin/alumnos/{{ $p['student']->id }}"><strong>{{ $p['student']->fullName() }}</strong></a><small>{{ DAY_SHORT[$p['group']->weekday] }} {{ substr($p['group']->starts_at, 0, 5) }} · {{ $p['student']->guardian?->phone ?: $p['student']->guardian?->email }}</small></td>
          <td class="t-nowrap">{{ $p['last'] ? fmt_date($p['last']) : 'Nunca ha venido' }}</td>
          <td class="num">{{ $p['missed'] + $p['excused'] }}<small>{{ $p['excused'] ? $p['excused'].' avisadas' : 'sin avisar' }}</small></td>
        </tr>
      @empty
        <tr><td colspan="3" class="muted">Todos los alumnos fijos han venido hace poco.</td></tr>
      @endforelse
    </tbody>
  </table></div>
</section>
</div>
@endsection
