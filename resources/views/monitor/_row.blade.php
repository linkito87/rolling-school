@php $s = $r['student']; $age = $s->age(); @endphp
<button type="button" class="pupil {{ $r['present'] ? 'is-on' : '' }} {{ $r['notified'] ? 'is-away' : '' }}" data-student="{{ $s->id }}" data-name="{{ $s->first_name }}" aria-pressed="{{ $r['present'] ? 'true' : 'false' }}">
  <span class="wheel" aria-hidden="true">{{ initials($s->fullName()) }}</span>
  <span class="pupil__main">
    <strong>{{ $s->fullName() }}</strong>
    @if ($r['notified'] || $age !== null)<small>{{ $r['notified'] ? 'Avisó que no viene' : $age.' años' }}</small>@endif
    @if ($s->health_notes)<span class="pupil__note">@icon('alert'){{ $s->health_notes }}</span>@endif
  </span>
  <span class="tag tag--{{ $r['kind'] }}" data-kind @if ($r['kind'] === 'regular') hidden @endif>{{ \App\Models\Attendance::KINDS[$r['kind']] ?? $r['kind'] }}</span>
  <span class="pupil__check" aria-hidden="true"></span>
</button>
