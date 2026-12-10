@extends('layouts.admin')

@section('content')
<div class="adm__head">
  <div><h1 class="h1">Papelera</h1></div>
</div>
<p class="listmeta"><span>Lo que eliminas en el panel queda aquí y se puede recuperar. Desde aquí también se puede eliminar para siempre: eso ya no tiene vuelta atrás.</span><span class="muted">{{ $total }} {{ $total === 1 ? 'elemento' : 'elementos' }}</span></p>

@if (! $total)
  <div class="card"><p class="muted" style="margin:0">La papelera está vacía.</p></div>
@endif

@foreach ($sections as $type => [$title, $help, $rows])
  @continue($rows->isEmpty())
  <section class="card crud" id="{{ $type }}">
    <div class="crud__head">
      <div><h2 class="h3">{{ $title }} <span class="tag">{{ $rows->count() }}</span></h2><p class="small muted">{{ $help }}</p></div>
    </div>
    <div class="tablewrap"><table class="table table--trash {{ $rows->contains(fn ($r) => $r['purge']) ? 'has-purge' : '' }}">
      <thead><tr><th>{{ $type === 'pagos' ? 'Pago' : 'Nombre' }}</th><th>Detalle</th><th>{{ $type === 'pagos' ? 'Anulado' : 'Eliminado' }}</th><th></th></tr></thead>
      <tbody>
        @foreach ($rows as $r)
          <tr>
            <td class="t-name">@if ($r['href'])<a href="{{ $r['href'] }}"><strong>{{ $r['name'] }}</strong></a>@else<strong>{{ $r['name'] }}</strong>@endif</td>
            <td>{{ $r['detail'] ?: '—' }}@if ($r['blocked'])<small class="trash__why">{{ $r['blocked'] }}@if ($r['blockedLink']) <a href="{{ $r['blockedLink'][0] }}">{{ $r['blockedLink'][1] }}</a>@endif</small>@endif</td>
            <td class="t-nowrap">{{ fmt_date($r['when'], true) }}</td>
            <td class="t-right crud__act">
              <form method="post" action="/admin/papelera/{{ $type }}/{{ $r['id'] }}/restaurar" data-confirm-title="¿{{ $type === 'pagos' ? 'Reabrir este pago' : 'Recuperar «'.$r['name'].'»' }}?" data-confirm="{{ $r['confirm'] }}" data-confirm-ok="{{ $type === 'pagos' ? 'Reabrir' : 'Recuperar' }}" data-confirm-tone="neutral">@csrf<button class="btn btn--sm btn--ghost" type="submit">@icon('undo') {{ $type === 'pagos' ? 'Reabrir' : 'Recuperar' }}</button></form>
              @if ($r['purge'])
                <form method="post" action="/admin/papelera/{{ $type }}/{{ $r['id'] }}/para-siempre" data-confirm-title="¿Eliminar para siempre «{{ $r['name'] }}»?" data-confirm="{{ $r['purge'] }}" data-confirm-ok="Eliminar para siempre">@csrf<button class="btn btn--sm btn--ghost btn--danger" type="submit">@icon('trash') Eliminar para siempre</button></form>
              @endif
            </td>
          </tr>
        @endforeach
      </tbody>
    </table></div>
  </section>
@endforeach
@endsection
