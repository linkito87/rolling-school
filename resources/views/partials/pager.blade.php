@if ($paginator->hasPages())
  <nav class="pager" aria-label="Páginas">
    @if ($paginator->onFirstPage())<span class="muted">‹ Anterior</span>@else<a href="{{ $paginator->previousPageUrl() }}">‹ Anterior</a>@endif
    <span>{{ $paginator->currentPage() }} / {{ $paginator->lastPage() }}</span>
    @if ($paginator->hasMorePages())<a href="{{ $paginator->nextPageUrl() }}">Siguiente ›</a>@else<span class="muted">Siguiente ›</span>@endif
  </nav>
@endif
