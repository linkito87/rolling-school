{{-- Casilla de condiciones: no se puede marcar hasta abrir el PDF. $label: texto de la casilla (HTML de confianza). --}}
@php($termsOn = \App\Support\Terms::available())
@php($opened = ! $termsOn || \App\Support\Terms::wasOpened())
<div class="terms {{ $opened ? 'is-open' : '' }}" data-terms>
  @if ($termsOn)
  <a class="terms__doc" href="/condiciones" target="_blank" rel="noopener" data-terms-open>
    <span class="terms__ico" aria-hidden="true">PDF</span>
    <span class="terms__txt"><strong>Condiciones de la escuela</strong><small>Se abren en una ventana nueva</small></span>
    <span class="terms__go" data-terms-state>{{ $opened ? 'Abiertas ✓' : 'Abrir y leer' }}</span>
  </a>
  @endif
  <label class="check terms__check">
    <input type="checkbox" name="terms" value="1" required @checked(old('terms') && $opened) @disabled(! $opened) data-terms-check>
    <span>{!! $label !!}</span>
  </label>
  <p class="terms__hint" data-terms-hint @if ($opened) hidden @endif>Para poder aceptarlas, ábrelas primero.</p>
</div>
