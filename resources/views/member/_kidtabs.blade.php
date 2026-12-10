@if ($students->count() > 1)
  <div class="kidtabs" role="tablist" data-kid-tabs>
    @foreach ($students as $s)
      <button type="button" role="tab" data-kid="{{ $s->id }}" class="{{ wheel_class($loop->index) }}">{{ $s->first_name }}</button>
    @endforeach
    <button type="button" role="tab" data-kid="all">Todos</button>
  </div>
@endif
