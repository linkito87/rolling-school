@php $s = $r['student']; @endphp
<button type="button" class="att {{ $r['present'] ? 'is-on' : '' }} {{ $r['notified'] ? 'is-notified' : '' }}" data-student="{{ $s->id }}" aria-pressed="{{ $r['present'] ? 'true' : 'false' }}">
  <span class="att__avatar">{{ initials($s->fullName()) }}</span>
  <span class="att__main">
    <strong>{{ $s->fullName() }}</strong>
    <small>{{ $r['notified'] ? 'Avisó que no viene' : ($s->age() !== null ? $s->age().' años' : '') }}{{ $s->health_notes ? ' · ⚠ '.\Illuminate\Support\Str::limit($s->health_notes, 40) : '' }}</small>
  </span>
  <span class="tag tag--{{ $r['kind'] }}" data-kind @if ($r['kind'] === 'regular') hidden @endif>{{ \App\Models\Attendance::KINDS[$r['kind']] ?? $r['kind'] }}</span>
  <span class="att__check" aria-hidden="true"></span>
</button>
