{{-- Historial: lista de apuntes con fecha, tipo y detalle. $events: ver App\Services\Timeline --}}
@if ($events->isEmpty())
  <p class="muted">Todavía no hay nada apuntado.</p>
@else
  <ol class="tl">
    @foreach ($events as $e)
      <li class="tl__item tl__item--{{ $e['kind'] }}">
        <time class="tl__when" datetime="{{ $e['at']->toIso8601String() }}">{{ fmt_date($e['at']) }}<small>{{ $e['at']->format('H:i') }}</small></time>
        <span class="tl__dot" aria-hidden="true"></span>
        <div class="tl__body">
          <span class="tag tag--xs tl__kind">{{ \App\Services\Timeline::KINDS[$e['kind']] ?? $e['kind'] }}</span>
          @if ($e['url'])<a href="{{ $e['url'] }}"><strong>{{ $e['title'] }}</strong></a>@else<strong>{{ $e['title'] }}</strong>@endif
          @if ($e['detail'] || $e['by'])<small>{{ $e['detail'] }}{{ $e['detail'] && $e['by'] ? ' · ' : '' }}{{ $e['by'] ? 'por '.$e['by'] : '' }}</small>@endif
        </div>
      </li>
    @endforeach
  </ol>
@endif
