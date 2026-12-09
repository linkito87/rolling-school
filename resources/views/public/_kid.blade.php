{{-- Bloque de un alumno en la inscripción. $i: índice, $s: valores previos --}}
@php $s = $s ?? []; @endphp
<div class="kid">
  <div class="kid__head">
    <span class="kid__title">Alumno <span data-num>{{ is_numeric($i) ? $i + 1 : '__n__' }}</span></span>
    <button type="button" class="link link--danger" data-remove>Quitar</button>
  </div>
  <div class="choice">
    <label><input type="radio" data-self-radio name="students[{{ $i }}][self]" value="1" @checked(($s['self'] ?? '1') === '1')><span>Yo mismo/a<small>Soy mayor de edad</small></span></label>
    <label><input type="radio" data-self-radio name="students[{{ $i }}][self]" value="0" @checked(($s['self'] ?? '1') === '0')><span>Un menor a mi cargo<small>Soy su madre, padre o tutor legal</small></span></label>
  </div>
  <div class="cols">
    <label class="field"><span>Nombre</span><input type="text" name="students[{{ $i }}][first_name]" value="{{ $s['first_name'] ?? '' }}" required maxlength="80" autocomplete="off"></label>
    <label class="field"><span>Apellidos</span><input type="text" name="students[{{ $i }}][last_name]" value="{{ $s['last_name'] ?? '' }}" required maxlength="120" autocomplete="off"></label>
    <label class="field"><span>Fecha de nacimiento</span><input type="date" name="students[{{ $i }}][birthdate]" value="{{ $s['birthdate'] ?? '' }}" required max="{{ today()->subDay()->toDateString() }}"></label>
  </div>
  <p class="field"><span><strong>Modalidad</strong></span></p>
  <div class="choice">
    @foreach (config('school.modalities') as $key => $label)
      <label><input type="radio" name="students[{{ $i }}][modality]" value="{{ $key }}" @checked(($s['modality'] ?? 'clasico') === $key)><span>{{ $label }}</span></label>
    @endforeach
  </div>
  <p class="field"><span><strong>Clases por semana</strong></span></p>
  <div class="choice">
    @foreach ([1, 2] as $w)
      <label><input type="radio" name="students[{{ $i }}][weekly]" value="{{ $w }}" @checked((string) ($s['weekly'] ?? '1') === (string) $w)><span>{{ $w }} {{ $w === 1 ? 'clase' : 'clases' }}<small>a la semana</small></span></label>
    @endforeach
  </div>
  <p class="field"><span><strong>Forma de pago</strong></span></p>
  <div class="choice">
    @foreach (config('school.period_labels') as $key => $label)
      <label><input type="radio" name="students[{{ $i }}][period]" value="{{ $key }}" @checked(($s['period'] ?? 'mensual') === $key)><span>{{ $label }}<b data-price-for="{{ $key }}">—</b></span></label>
    @endforeach
  </div>
  <label class="field"><span>Salud, alergias o algo que debamos saber <small>opcional</small></span><textarea name="students[{{ $i }}][health_notes]" rows="2" maxlength="500">{{ $s['health_notes'] ?? '' }}</textarea></label>
</div>
