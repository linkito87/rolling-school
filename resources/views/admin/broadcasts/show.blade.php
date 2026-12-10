@extends('layouts.admin', ['scripts' => ['broadcast.js']])

@php $draft = $b->status === 'draft'; @endphp

@section('content')
<a class="back" href="/admin/avisos">← Avisos</a>
<div class="adm__head">
  <div><p class="eyebrow">{{ \App\Models\Broadcast::KINDS[$b->kind] ?? 'Aviso' }} · {{ $b->audience }}</p><h1 class="h1">{{ $b->subject }}</h1></div>
  <div class="actions">
    <span class="tag tag--{{ ['draft' => 'pending', 'sending' => 'trial', 'done' => 'ok'][$b->status] ?? '' }}">{{ $b->statusLabel() }}</span>
    @if ($draft)
      <form method="post" action="/admin/avisos/{{ $b->id }}/descartar" data-confirm-title="¿Descartar este borrador?" data-confirm="No se ha enviado nada. Podrás recuperarlo desde la Papelera." data-confirm-ok="Descartar">@csrf<button class="btn btn--ghost btn--danger" type="submit">@icon('trash') Descartar</button></form>
      <form method="post" action="/admin/avisos/{{ $b->id }}/prueba">@csrf<button class="btn btn--ghost" type="submit" title="Te llega solo a ti">@icon('mail') Enviarme una prueba</button></form>
      <form method="post" action="/admin/avisos/{{ $b->id }}/enviar" data-confirm-title="¿Enviar a {{ $b->total }} {{ $b->total === 1 ? 'cuenta' : 'cuentas' }}?" data-confirm="Sale un email a cada cuenta de la lista. Una vez enviado no se puede deshacer.{{ \App\Support\TestMode::on() ? ' Estás en modo test: los emails no llegan a las familias.' : '' }}" data-confirm-ok="Enviar ahora" data-confirm-tone="neutral">@csrf<button class="btn" type="submit" @disabled($b->total === 0)>@icon('mail') Enviar a {{ $b->total }} {{ $b->total === 1 ? 'cuenta' : 'cuentas' }}</button></form>
    @elseif ($b->status === 'done' && $b->failed)
      <form method="post" action="/admin/avisos/{{ $b->id }}/reintentar">@csrf<button class="btn btn--ghost" type="submit">@icon('repeat') Reintentar los {{ $b->failed }} con error</button></form>
    @endif
  </div>
</div>

@if ($draft)
  <div class="alert alert--info"><span class="alert__ico">i</span><div><strong>Es un borrador: no se ha enviado nada.</strong> Repasa la lista y el texto. Puedes quitar cuentas de la lista antes de enviar.</div></div>
@else
  <section class="card progress" data-broadcast="{{ $b->status === 'sending' ? '/admin/avisos/'.$b->id.'/lote' : '' }}">
    <div class="progress__head">
      <strong><span data-bc-sent>{{ $b->sent }}</span> de {{ $b->total }} enviados</strong>
      <span class="muted small" data-bc-state>{{ $b->status === 'sending' ? 'Enviando… puedes dejar esta página abierta.' : 'Terminado el '.fmt_date($b->finished_at, true).'.' }}</span>
    </div>
    <div class="progress__bar" role="progressbar" aria-valuemin="0" aria-valuemax="{{ $b->total }}" aria-valuenow="{{ $b->sent }}"><i data-bc-bar style="width: {{ $b->total ? round(($b->sent + $b->failed) / $b->total * 100) : 0 }}%"></i></div>
    <p class="small {{ $b->failed ? 'sf__due' : 'muted' }}" data-bc-failed @if (! $b->failed) hidden @endif><span data-bc-failed-n>{{ $b->failed }}</span> con error. Revisa el email de esas cuentas y reinténtalo.</p>
  </section>
@endif

<div class="sf__cols sf__cols--wide">
  <section class="card crud">
    <div class="crud__head">
      <div><h2 class="h3">{{ $draft ? 'Lo recibirán' : 'Destinatarios' }} <span class="tag">{{ $recipients->count() }}</span></h2><p class="small muted">Una fila por cuenta: llega al email de acceso.</p></div>
    </div>
    <div class="tablewrap"><table class="table">
      <thead><tr><th>Cuenta</th><th>Alumnos</th><th class="t-right">{{ $draft ? '' : 'Estado' }}</th></tr></thead>
      <tbody>
        @forelse ($recipients as $r)
          <tr>
            <td class="t-mail"><a href="/admin/titulares/{{ $r->user_id }}">{{ $r->user?->displayName() }}</a><small>{{ $r->user?->email }}</small></td>
            <td>{{ $r->user?->students->where('status', '!=', 'cancelled')->map->first_name->implode(', ') ?: '—' }}</td>
            <td class="t-right crud__act">
              @if ($draft)
                <form method="post" action="/admin/avisos/{{ $b->id }}/quitar/{{ $r->id }}">@csrf<button class="btn btn--sm btn--ghost" type="submit">@icon('x') Quitar</button></form>
              @else
                <span class="tag tag--{{ ['sent' => 'ok', 'failed' => 'ko', 'pending' => 'pending', 'sending' => 'trial'][$r->status] ?? '' }}">{{ \App\Models\BroadcastRecipient::STATUSES[$r->status] ?? $r->status }}</span>@if ($r->error)<small title="{{ $r->error }}">{{ \Illuminate\Support\Str::limit($r->error, 50) }}</small>@elseif ($r->status === 'sent')<small>{{ fmt_date($r->sent_at, true) }}</small>@endif
              @endif
            </td>
          </tr>
        @empty
          <tr><td colspan="3" class="muted">No queda ninguna cuenta en la lista.</td></tr>
        @endforelse
      </tbody>
    </table></div>
  </section>

  <section class="card">
    <h2 class="h3">Así les llega</h2>
    <div class="mailprev">
      <p class="mailprev__subject">{{ $b->subject }} · Rolling School</p>
      @foreach ($lines as $line)<p>{{ $line }}</p>@endforeach
      <p><span class="mailprev__btn">{{ $cta }}</span></p>
    </div>
    @if ($b->kind === 'card')<p class="small muted mt-s">El botón es un enlace personal: entra directamente en Mi cuenta para guardar la tarjeta. Sirve una vez y caduca en 48 horas.</p>@endif
    <dl class="sf__kv sf__kv--1 mt-s">
      <div><dt>Creado</dt><dd>{{ fmt_date($b->created_at, true) }}{{ $b->author ? ' · '.$b->author->displayName() : '' }}</dd></div>
      @if ($b->started_at)<div><dt>Enviado</dt><dd>{{ fmt_date($b->started_at, true) }}</dd></div>@endif
    </dl>
  </section>
</div>
@endsection
