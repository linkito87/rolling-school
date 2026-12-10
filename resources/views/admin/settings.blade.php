@extends('layouts.admin')

@section('content')
<div class="adm__head"><h1 class="h1">Tarifas y niveles</h1></div>
<div class="adm__grid">
  <section class="card">
    <h2 class="h3">Tarifas</h2>
    <p class="small muted">Importe de cada periodo. Se aplican a las nuevas inscripciones; los alumnos actuales mantienen su cuota (puedes cambiarla en su ficha). Matrícula: {{ money(config('school.enrollment_fee_cents')) }}.</p>
    <form method="post" action="/admin/ajustes/tarifas">
      @csrf
      @foreach (config('school.modalities') as $mk => $mv)
        <h3 class="h3 mt-s">{{ $mv }}</h3>
        <div class="tablewrap"><table class="table pricegrid">
          <thead><tr><th></th>@foreach (config('school.period_labels') as $pk => $pv)<th>{{ $pv }}</th>@endforeach</tr></thead>
          <tbody>
            @foreach ([1, 2] as $w)
              <tr><th>{{ $w }} {{ $w === 1 ? 'clase' : 'clases' }}/sem.</th>
                @foreach (config('school.period_labels') as $pk => $pv)
                  <td><span class="money-in"><input type="number" step="0.01" min="0" name="price[{{ $mk }}][{{ $w }}][{{ $pk }}]" value="{{ isset($prices[$mk][$w][$pk]) ? number_format($prices[$mk][$w][$pk] / 100, 2, '.', '') : '' }}" aria-label="{{ $w }} {{ $w === 1 ? 'clase' : 'clases' }}/sem. · {{ config('school.period_labels')[$pk] }}"><i>€</i></span></td>
                @endforeach
              </tr>
            @endforeach
          </tbody>
        </table></div>
      @endforeach
      <button class="btn btn--sm mt-s" type="submit">Guardar tarifas</button>
    </form>
  </section>
  <section class="card">
    <h2 class="h3">Niveles</h2>
    <form method="post" action="/admin/ajustes/niveles">
      @csrf
      @foreach ($levels as $l)
        <div class="row" style="margin-bottom:.4rem">
          <input type="number" name="levels[{{ $l->id }}][position]" value="{{ $l->position }}" style="width:64px;flex:none" aria-label="Orden">
          <input type="text" name="levels[{{ $l->id }}][name]" value="{{ $l->name }}" style="flex:1" aria-label="Nombre">
          <button class="link link--danger" type="submit" form="del-level-{{ $l->id }}">Eliminar</button>
        </div>
      @endforeach
      <label class="field mt-s"><span>Nuevo nivel</span><input type="text" name="new" maxlength="60" placeholder="p. ej. Competición"></label>
      <button class="btn btn--sm" type="submit">Guardar niveles</button>
    </form>
    @foreach ($levels as $l)
      <form method="post" action="/admin/ajustes/niveles/{{ $l->id }}/eliminar" id="del-level-{{ $l->id }}" hidden
        data-confirm-title="¿Eliminar el nivel «{{ $l->name }}»?" data-confirm="Los alumnos y clases con este nivel lo conservan en su historial, pero no se podrá elegir para nuevas altas." data-confirm-ok="Eliminar nivel">@csrf</form>
    @endforeach
  </section>
</div>
@endsection
