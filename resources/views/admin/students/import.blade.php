@extends('layouts.admin')

@section('content')
<a class="back" href="/admin/alumnos">← Alumnos</a>
<div class="adm__head"><h1 class="h1">Importar alumnos</h1></div>

<ol class="imp__steps">
  <li class="is-on"><b>1</b> Subir el Excel</li>
  <li><b>2</b> Revisar</li>
  <li><b>3</b> Importar</li>
</ol>

<div class="imp__grid">
  <section class="card">
    <h2 class="h3">Sube el Excel</h2>
    <p class="small muted">Rellena la plantilla (una fila por alumno) y súbela. Antes de guardar nada verás una revisión fila por fila, con los errores marcados.</p>
    <form method="post" action="/admin/alumnos/importar" enctype="multipart/form-data" class="imp__form">
      @csrf
      <label class="imp__drop">
        <span class="imp__drop-t">Elige el archivo .xlsx</span>
        <span class="small muted">Hasta 1.000 alumnos y 5 MB</span>
        <input type="file" name="file" accept=".xlsx,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet" required>
      </label>
      <button class="btn">@icon('eye') Revisar</button>
    </form>
    <ul class="imp__notes small">
      <li>No se envía ningún email ni aviso a nadie.</li>
      <li>Todos quedan con la etiqueta <span class="tag tag--label">{{ \App\Services\StudentImporter::TAG }}</span> para encontrarlos después.</li>
      <li>Hermanos con el mismo email de acceso quedan en la misma cuenta.</li>
      <li>El próximo cobro se pasa siempre al día 5 siguiente (30/03 → 05/04).</li>
    </ul>
  </section>

  <section class="card">
    <h2 class="h3">Plantilla</h2>
    <p class="small muted">Trae dos filas de ejemplo y una hoja «Instrucciones». Las columnas en amarillo son obligatorias.</p>
    <a class="btn btn--ghost" href="/admin/alumnos/importar/plantilla.xlsx">@icon('download') Descargar plantilla</a>
    <details class="imp__cols">
      <summary>Ver las columnas</summary>
      <dl>
        @foreach ($columns as [$title, $required, $help])
          <dt>{{ $title }} @if ($required)<span class="tag tag--xs">obligatoria</span>@endif</dt>
          <dd>{{ $help ?: '—' }}</dd>
        @endforeach
        <dt>Niveles que existen</dt><dd>{{ $levels->join(', ') ?: 'Ninguno' }}</dd>
      </dl>
    </details>
  </section>
</div>
@endsection
