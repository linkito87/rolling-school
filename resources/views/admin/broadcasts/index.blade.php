@extends('layouts.admin')

@section('content')
<div class="adm__head">
  <h1 class="h1">Avisos</h1>
  <div class="actions"><a class="btn" href="/admin/avisos/nuevo">@icon('plus') Nuevo aviso</a></div>
</div>

<nav class="tabs" aria-label="Avisos">
  <a href="/admin/avisos" {!! $tab === 'avisos' ? 'aria-current="page"' : '' !!}>Avisos a familias</a>
  <a href="/admin/avisos?tab=emails" {!! $tab === 'emails' ? 'aria-current="page"' : '' !!}>Emails enviados</a>
</nav>

@if ($tab === 'avisos')
<section class="card crud">
  <div class="crud__head">
    <div><h2 class="h3">Avisos a familias <span class="tag">{{ $broadcasts->total() }}</span></h2><p class="small muted">Mensajes a una clase, una modalidad o a todas las familias. Primero se guarda un borrador con la lista de cuentas; no sale ningún email hasta que pulsas «Enviar».</p></div>
  </div>
  <div class="tablewrap"><table class="table">
    <thead><tr><th>Fecha</th><th>Asunto</th><th>Para</th><th>Estado</th><th>Creado por</th><th></th></tr></thead>
    <tbody>
      @forelse ($broadcasts as $b)
        <tr>
          <td class="t-nowrap">{{ fmt_date($b->started_at ?? $b->created_at, true) }}</td>
          <td class="t-name"><a href="/admin/avisos/{{ $b->id }}"><strong>{{ $b->subject }}</strong></a><small>{{ \App\Models\Broadcast::KINDS[$b->kind] ?? $b->kind }}</small></td>
          <td>{{ $b->audience }}<small>{{ $b->total }} {{ $b->total === 1 ? 'cuenta' : 'cuentas' }}</small></td>
          <td><span class="tag tag--{{ ['draft' => 'pending', 'sending' => 'trial', 'done' => 'ok'][$b->status] ?? '' }}">{{ $b->statusLabel() }}</span>@if ($b->status !== 'draft')<small>{{ $b->sent }} de {{ $b->total }}{{ $b->failed ? ' · '.$b->failed.' con error' : '' }}</small>@endif</td>
          <td>{{ $b->author?->displayName() ?? '—' }}</td>
          <td class="t-right crud__act"><a class="btn btn--sm btn--ghost" href="/admin/avisos/{{ $b->id }}">@icon('eye') {{ $b->status === 'draft' ? 'Revisar' : 'Ver' }}</a></td>
        </tr>
      @empty
        <tr><td colspan="6" class="muted">Todavía no has enviado ningún aviso.</td></tr>
      @endforelse
    </tbody>
  </table></div>
  {{ $broadcasts->links('partials.pager') }}
</section>
@else
<form class="filters" method="get">
  <input type="hidden" name="tab" value="emails">
  <input type="search" name="q" value="{{ $q }}" placeholder="Email o asunto…">
  <div class="filters__end">
    @if ($q !== '')<a class="btn btn--ghost" href="/admin/avisos?tab=emails">@icon('x') Quitar filtros</a>@endif
    <button class="btn" type="submit">@icon('search') Buscar</button>
  </div>
</form>
<section class="card crud">
  <div class="crud__head">
    <div><h2 class="h3">Emails enviados <span class="tag">{{ $mails->total() }}</span></h2><p class="small muted">Todo lo que sale de la plataforma: códigos de acceso, recibos, enlaces de pago, cambios de clase y avisos. Sirve para responder a «no me ha llegado nada».</p></div>
  </div>
  <div class="tablewrap"><table class="table">
    <thead><tr><th>Fecha</th><th>Para</th><th>Asunto</th><th>Tipo</th></tr></thead>
    <tbody>
      @forelse ($mails as $m)
        <tr>
          <td class="t-nowrap">{{ fmt_date($m->created_at, true) }}</td>
          <td class="t-mail">@if ($m->user)<a href="/admin/titulares/{{ $m->user_id }}">{{ $m->email }}</a><small>{{ $m->user->name }}</small>@else{{ $m->email }}@endif</td>
          <td>{{ $m->subject }}</td>
          <td><span class="tag">{{ \App\Models\MailLog::KINDS[$m->kind] ?? 'Email' }}</span>@if ($m->test)<small>Modo test: no llegó a la familia</small>@endif</td>
        </tr>
      @empty
        <tr><td colspan="4" class="muted">{{ $q !== '' ? 'Ningún email con esa búsqueda.' : 'Todavía no hay emails apuntados. Se registran desde hoy.' }}</td></tr>
      @endforelse
    </tbody>
  </table></div>
  {{ $mails->links('partials.pager') }}
</section>
@endif
@endsection
