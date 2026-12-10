@extends('layouts.admin')

@section('content')
<div class="adm__head"><h1 class="h1">Buscar</h1></div>

<form class="filters" method="get" action="/admin/buscar">
  <input type="search" name="q" value="{{ $q }}" placeholder="Nombre, email, teléfono, documento o nº de recibo…" autofocus>
  <div class="filters__end"><button class="btn" type="submit">@icon('search') Buscar</button></div>
</form>

@if (mb_strlen($q) < 2)
  <div class="card empty"><h2 class="h3">Busca en todo el panel</h2><p class="muted">Alumnos y cuentas por nombre, email, teléfono o documento; pagos por número de recibo; clases por día, nivel o monitor.</p></div>
@elseif (! $groups)
  <div class="card empty"><h2 class="h3">Nada con «{{ $q }}»</h2><p class="muted">Prueba con menos letras o con otro dato: un apellido, parte del email o las últimas cifras del teléfono.</p></div>
@else
  <div class="listmeta"><span>{{ $total }} {{ $total === 1 ? 'resultado' : 'resultados' }} para «{{ $q }}»</span></div>
  @foreach ($groups as $g)
    <section class="card crud">
      <div class="crud__head"><div><h2 class="h3">{{ $g['title'] }} <span class="tag">{{ $g['items']->count() }}</span></h2></div></div>
      <div class="tablewrap"><table class="table">
        <tbody>
          @foreach ($g['items'] as $r)
            <tr><td class="t-name"><a href="{{ $r['url'] }}"><strong>{{ $r['title'] }}</strong></a><small>{{ $r['sub'] }}</small></td><td class="t-right crud__act"><a class="btn btn--sm btn--ghost" href="{{ $r['url'] }}">@icon('eye') Abrir</a></td></tr>
          @endforeach
        </tbody>
      </table></div>
    </section>
  @endforeach
@endif
@endsection
