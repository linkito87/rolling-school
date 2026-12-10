@extends('layouts.admin')

@php $to = old('to', $ids ? 'alumnos' : 'todos'); @endphp

@section('content')
<a class="back" href="/admin/avisos">← Avisos</a>
<div class="adm__head"><h1 class="h1">Nuevo aviso</h1></div>

<form method="post" action="/admin/avisos" class="alta">
  @csrf
  <div class="alta__main">
    <section class="card alta__sec" data-switch="to">
      <header class="alta__h"><span class="alta__n">1</span><div><h2 class="h3">A quién</h2><p>Llega al email de acceso de cada cuenta, una sola vez aunque tenga varios alumnos. Los alumnos de baja no lo reciben.</p></div></header>
      <div class="radios">
        @if ($ids)<label><input type="radio" name="to" value="alumnos" @checked($to === 'alumnos')><span>Los {{ count($ids) }} que has marcado</span></label>@endif
        @foreach (\App\Services\Broadcaster::AUDIENCES as $k => $v)
          <label><input type="radio" name="to" value="{{ $k }}" @checked($to === $k)><span>{{ $v }}</span></label>
        @endforeach
      </div>
      @if ($ids)
        <div data-switch-for="alumnos">
          @foreach ($ids as $id)<input type="hidden" name="ids[]" value="{{ $id }}">@endforeach
          <p class="small muted mb-field">{{ $picked->take(12)->map->fullName()->implode(', ') }}{{ $picked->count() > 12 ? ' y '.($picked->count() - 12).' más' : '' }}.</p>
        </div>
      @endif
      <div class="alta__grid">
        <label class="field" data-switch-for="clase"><span>Clase</span><select name="group_id"><option value="">Elige una clase</option>@foreach ($groups as $g)<option value="{{ $g->id }}" @selected(old('group_id') == $g->id)>{{ $g->label() }} · {{ $g->active_students_count }} alumnos</option>@endforeach</select></label>
        <label class="field" data-switch-for="modalidad"><span>Modalidad</span><select name="modality">@foreach (config('school.modalities') as $k => $v)<option value="{{ $k }}" @selected(old('modality') === $k)>{{ $v }}</option>@endforeach</select></label>
        <label class="field" data-switch-for="nivel"><span>Nivel</span><select name="level_id"><option value="">Elige un nivel</option>@foreach ($levels as $l)<option value="{{ $l->id }}" @selected(old('level_id') == $l->id)>{{ $l->name }}</option>@endforeach</select></label>
        <label class="field" data-switch-for="etiqueta"><span>Etiqueta</span><select name="tag"><option value="">{{ $tags->isEmpty() ? 'No hay etiquetas' : 'Elige una etiqueta' }}</option>@foreach ($tags as $t)<option value="{{ $t }}" @selected(old('tag') === $t)>{{ $t }}</option>@endforeach</select></label>
      </div>
    </section>

    <section class="card alta__sec">
      <header class="alta__h"><span class="alta__n">2</span><div><h2 class="h3">Mensaje</h2><p>Texto sencillo, con tuteo. Cada línea es un párrafo. Al final lleva un botón «Abrir mi app».</p></div></header>
      <label class="field"><span>Asunto</span><input type="text" name="subject" value="{{ old('subject') }}" maxlength="150" required placeholder="El viernes no hay clase"></label>
      <label class="field"><span>Mensaje</span><textarea name="body" rows="9" required maxlength="5000" placeholder="Hola, familias:&#10;&#10;El viernes 18 la pista está cerrada por el festival. Las clases de ese día se recuperan…">{{ old('body') }}</textarea></label>
    </section>
  </div>

  <aside class="alta__aside">
    <div class="card alta__sum">
      <p class="alta__sum-k">Siguiente paso</p>
      <p class="alta__sum-name">Guardar y revisar</p>
      <p class="alta__sum-plan">No se envía nada todavía.</p>
      <ul class="alta__steps">
        <li>Guardamos el aviso como borrador.</li>
        <li>Ves la lista exacta de cuentas y cómo queda el email.</li>
        <li>Puedes enviarte una prueba, y lo envías cuando quieras.</li>
      </ul>
      <button class="btn btn--block" type="submit">@icon('check') Guardar borrador y revisar</button>
    </div>
  </aside>
</form>
@endsection
