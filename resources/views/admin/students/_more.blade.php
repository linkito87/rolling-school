{{-- Datos personales y persona de contacto del alumno. $s = Student (puede ser nuevo) --}}
<div class="cols">
  <label class="field"><span>Género</span>
    <select name="gender"><option value="">—</option>@foreach (\App\Models\Student::GENDERS as $k => $v)<option value="{{ $k }}" @selected(old('gender', $s->gender) === $k)>{{ $v }}</option>@endforeach</select></label>
  <label class="field"><span>Fecha de alta</span><input type="date" name="enrolled_on" value="{{ old('enrolled_on', $s->enrolled_on?->toDateString() ?? ($s->exists ? '' : today()->toDateString())) }}"></label>
  <label class="field"><span>Documento</span>
    <select name="document_type"><option value="">—</option>@foreach (\App\Models\Student::DOCUMENTS as $k => $v)<option value="{{ $k }}" @selected(old('document_type', $s->document_type) === $k)>{{ $v }}</option>@endforeach</select></label>
  <label class="field"><span>Número de documento</span><input type="text" name="document_number" value="{{ old('document_number', $s->document_number) }}" maxlength="30" autocomplete="off"></label>
</div>
<fieldset class="subfield">
  <legend>Persona de contacto <small>opcional · p. ej. madre, padre o a quien llamar</small></legend>
  <div class="cols cols--3">
    <label class="field"><span>Nombre</span><input type="text" name="contact_first_name" value="{{ old('contact_first_name', $s->contact_first_name) }}" maxlength="80"></label>
    <label class="field"><span>Apellidos</span><input type="text" name="contact_last_name" value="{{ old('contact_last_name', $s->contact_last_name) }}" maxlength="120"></label>
    <label class="field"><span>Teléfono</span><input type="tel" name="contact_phone" value="{{ old('contact_phone', $s->contact_phone) }}" maxlength="30"></label>
  </div>
</fieldset>
