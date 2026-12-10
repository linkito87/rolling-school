{{-- Los informes son páginas distintas con las mismas pestañas que las fichas. --}}
<nav class="sf__tabs sf__tabs--pages" aria-label="Informes">
  @foreach (['/admin/informes' => 'Ingresos', '/admin/informes/asistencia' => 'Asistencia'] as $href => $label)
    <a href="{{ $href }}" @if (request()->is(ltrim($href, '/'))) aria-current="page" @endif>{{ $label }}</a>
  @endforeach
</nav>
