{{-- Altas y bajas por mes: columnas agrupadas, dibujadas en el servidor (sin JS para verse). --}}
@php
$rows = $trend['months'];
$n = count($rows);
$W = 600; $H = 220; $L = 30; $R = 6; $T = 16; $B = 26;
$pw = $W - $L - $R; $ph = $H - $T - $B;
$max = max(1, ...array_map(fn ($r) => max($r['in'], $r['out']), $rows));
// Tope del eje: un número redondo por encima del máximo.
$step = $max <= 4 ? 1 : ($max <= 10 ? 2 : ($max <= 25 ? 5 : ($max <= 50 ? 10 : ($max <= 100 ? 20 : 50))));
$top = (int) (ceil($max / $step) * $step);
$band = $pw / max(1, $n);
$bw = min(22, ($band - 10) / 2);
$y = fn ($v) => $T + $ph - ($v / $top) * $ph;
// Columna con la punta redondeada y la base recta.
$col = function (float $x, int $v) use ($bw, $y, $T, $ph) {
    if ($v <= 0) { return ''; }
    $y0 = $T + $ph; $y1 = $y($v); $r = min(4, $bw / 2, $y0 - $y1);
    return sprintf('M%.1f %.1f V%.1f Q%.1f %.1f %.1f %.1f H%.1f Q%.1f %.1f %.1f %.1f V%.1f Z', $x, $y0, $y1 + $r, $x, $y1, $x + $r, $y1, $x + $bw - $r, $x + $bw, $y1, $x + $bw, $y1 + $r, $y0);
};
@endphp
<figure class="viz" data-viz>
  <svg viewBox="0 0 {{ $W }} {{ $H }}" role="img" aria-label="Altas y bajas por mes en los últimos {{ $n }} meses: {{ $trend['in'] }} altas y {{ $trend['out'] }} bajas. Los datos están en la tabla de debajo.">
    @for ($v = 0; $v <= $top; $v += $step)
      <line class="viz__grid" x1="{{ $L }}" x2="{{ $W - $R }}" y1="{{ round($y($v), 1) }}" y2="{{ round($y($v), 1) }}"/>
      <text class="viz__tick" x="{{ $L - 8 }}" y="{{ round($y($v) + 4, 1) }}" text-anchor="end">{{ $v }}</text>
    @endfor
    @foreach ($rows as $i => $r)
      @php $cx = $L + $band * $i + $band / 2; $last = $i === $n - 1; @endphp
      <g class="viz__band" tabindex="0" data-tip="{{ $r['label'] }}" data-tip-rows="{{ json_encode([['Altas', $r['in'], 'in'], ['Bajas', $r['out'], 'out'], ['Diferencia', ($r['in'] - $r['out'] > 0 ? '+' : '').($r['in'] - $r['out']), null]]) }}">
        <rect class="viz__hit" x="{{ round($L + $band * $i, 1) }}" y="{{ $T }}" width="{{ round($band, 1) }}" height="{{ $ph + $B }}"/>
        <path class="viz__in" d="{{ $col($cx - $bw - 1, $r['in']) }}"/>
        <path class="viz__out" d="{{ $col($cx + 1, $r['out']) }}"/>
        @if ($last)
          @if ($r['in'])<text class="viz__val" x="{{ round($cx - 1 - $bw / 2, 1) }}" y="{{ round($y($r['in']) - 5, 1) }}" text-anchor="middle">{{ $r['in'] }}</text>@endif
          @if ($r['out'])<text class="viz__val" x="{{ round($cx + 1 + $bw / 2, 1) }}" y="{{ round($y($r['out']) - 5, 1) }}" text-anchor="middle">{{ $r['out'] }}</text>@endif
        @endif
        <text class="viz__tick" x="{{ round($cx, 1) }}" y="{{ $H - 8 }}" text-anchor="middle">{{ $r['short'] }}</text>
      </g>
    @endforeach
    <line class="viz__axis" x1="{{ $L }}" x2="{{ $W - $R }}" y1="{{ $T + $ph }}" y2="{{ $T + $ph }}"/>
  </svg>
  <figcaption class="viz__legend">
    <span><i class="viz__key viz__key--in"></i>Altas <strong>{{ $trend['in'] }}</strong></span>
    <span><i class="viz__key viz__key--out"></i>Bajas <strong>{{ $trend['out'] }}</strong></span>
    @if ($trend['undated'])<span class="viz__note">{{ $trend['undated'] }} {{ $trend['undated'] === 1 ? 'baja antigua no tiene fecha y no aparece' : 'bajas antiguas no tienen fecha y no aparecen' }}.</span>@endif
  </figcaption>
  <details class="sf__more viz__table">
    <summary>Ver en tabla</summary>
    <div class="tablewrap"><table class="table">
      <thead><tr><th>Mes</th><th class="num">Altas</th><th class="num">Bajas</th><th class="num">Diferencia</th></tr></thead>
      <tbody>@foreach (array_reverse($rows) as $r)<tr><td>{{ $r['label'] }}</td><td class="num">{{ $r['in'] }}</td><td class="num">{{ $r['out'] }}</td><td class="num">{{ ($r['in'] - $r['out'] > 0 ? '+' : '').($r['in'] - $r['out']) }}</td></tr>@endforeach</tbody>
    </table></div>
  </details>
</figure>
