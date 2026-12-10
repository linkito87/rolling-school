{{-- Nueva clase: $id del diálogo y $preset (modalidad ya elegida, o null). --}}
<dialog class="sheet" id="{{ $id }}" aria-labelledby="{{ $id }}-title" @if ($autoopen ?? false) data-autoopen @endif>
  <header class="sheet__head">
    <div><p class="sheet__eyebrow">{{ $preset ? modality_label($preset) : 'Clases' }}</p><h2 class="h3" id="{{ $id }}-title">Nueva clase</h2></div>
    <button type="button" class="sheet__x" data-close aria-label="Cerrar">×</button>
  </header>
  <form method="post" action="/admin/clases">
    @csrf
    @if ($preset)
      <input type="hidden" name="modality" value="{{ $preset }}">
    @else
      <p class="field field--label"><span>Modalidad</span></p>
      <div class="radios">@foreach (config('school.modalities') as $k => $v)<label><input type="radio" name="modality" value="{{ $k }}" @checked(old('modality', array_key_first(config('school.modalities'))) === $k) required><span>{{ $v }}</span></label>@endforeach</div>
    @endif
    <label class="field"><span>Nivel</span><select name="level_id"><option value="">Todos los niveles</option>@foreach ($levels as $l)<option value="{{ $l->id }}" @selected((int) old('level_id') === $l->id)>{{ $l->name }}</option>@endforeach</select></label>
    <p class="field field--label"><span>Días de la semana <small>marca todos los días en que se da</small></span></p>
    <div class="daypick mb-field">@foreach (DAY_SHORT as $d => $n)<label><input type="checkbox" name="days[]" value="{{ $d }}" @checked(in_array($d, array_map('intval', (array) old('days', []))))><span>{{ $n }}</span></label>@endforeach</div>
    <div class="cols">
      <label class="field"><span>Empieza</span><input type="time" name="starts_at" value="{{ old('starts_at', '18:00') }}" step="300" required></label>
      <label class="field"><span>Termina</span><input type="time" name="ends_at" value="{{ old('ends_at', '19:00') }}" step="300" required></label>
      <label class="field"><span>Plazas <small>cada día</small></span><input type="number" name="capacity" min="1" max="200" value="{{ old('capacity', 15) }}" required></label>
      <label class="field"><span>Monitor</span><select name="monitor_id"><option value="">Sin asignar</option>@foreach ($monitors as $m)<option value="{{ $m->id }}" @selected((int) old('monitor_id') === $m->id)>{{ $m->displayName() }}</option>@endforeach</select></label>
    </div>
    <label class="field"><span>Sala / pista <small>opcional</small></span><input type="text" name="location" value="{{ old('location') }}" maxlength="80"></label>
    <p class="small muted">Cada día marcado tiene su propia lista de alumnos. Después podrás abrir cada día para añadirlos.</p>
    <div class="sheet__foot"><button type="button" class="btn btn--ghost" data-close>Cancelar</button><button class="btn" type="submit">@icon('plus') Crear clase</button></div>
  </form>
</dialog>
