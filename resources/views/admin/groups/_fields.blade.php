<form method="post" action="/admin/clases{{ $group->exists ? '/'.$group->id : '' }}" class="card">
  @csrf
  <h2 class="h3">{{ $group->exists ? 'Datos de la clase' : 'Cuándo y para quién' }}</h2>
  <p class="field field--label"><span>Modalidad</span></p>
  <div class="radios">@foreach (config('school.modalities') as $k => $v)<label><input type="radio" name="modality" value="{{ $k }}" @checked(old('modality', $group->modality) === $k)><span>{{ $v }}</span></label>@endforeach</div>
  <p class="field field--label"><span>Día de la semana</span></p>
  <div class="daypick mb-field">@foreach (DAY_NAMES as $d => $n)<label><input type="radio" name="weekday" value="{{ $d }}" @checked((int) old('weekday', $group->weekday) === $d)><span>{{ $n }}</span></label>@endforeach</div>
  <div class="sf__grid">
    <label class="field"><span>Empieza</span><input type="time" name="starts_at" value="{{ old('starts_at', substr((string) $group->starts_at, 0, 5)) }}" required></label>
    <label class="field"><span>Termina</span><input type="time" name="ends_at" value="{{ old('ends_at', substr((string) $group->ends_at, 0, 5)) }}" required></label>
    <label class="field"><span>Nivel</span><select name="level_id"><option value="">Todos los niveles</option>@foreach ($levels as $l)<option value="{{ $l->id }}" @selected(old('level_id', $group->level_id) == $l->id)>{{ $l->name }}</option>@endforeach</select></label>
    <label class="field"><span>Plazas</span><input type="number" name="capacity" min="1" max="200" value="{{ old('capacity', $group->capacity) }}" required></label>
    <label class="field"><span>Monitor</span><select name="monitor_id"><option value="">Sin asignar</option>@foreach ($monitors as $m)<option value="{{ $m->id }}" @selected(old('monitor_id', $group->monitor_id) == $m->id)>{{ $m->displayName() }}</option>@endforeach</select></label>
    <label class="field"><span>Sala / pista <small>opcional</small></span><input type="text" name="location" value="{{ old('location', $group->location) }}" maxlength="80"></label>
  </div>
  @if ($monitors->isEmpty())<p class="small muted">Para asignar monitores, añádelos primero en <a href="/admin/equipo">Equipo</a>.</p>@endif
  @if ($group->exists)
    <div class="sf__save">
      <button class="btn btn--sm" type="submit" name="notify" value="0">@icon('check') Guardar</button>
      <button class="btn btn--sm btn--ghost" type="submit" name="notify" value="1">@icon('mail') Guardar y avisar por email</button>
    </div>
    <p class="small muted">Si cambias el día, la hora o el lugar, «Guardar y avisar» prepara el aviso para las familias con alumnos activos en esta clase: lo revisas y lo envías tú. Con «Guardar» no se envía nada.</p>
  @else
    <div class="sf__save"><button class="btn btn--sm" type="submit">@icon('check') Guardar clase</button></div>
  @endif
</form>
