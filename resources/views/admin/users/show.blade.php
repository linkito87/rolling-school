@extends('layouts.admin')

@section('content')
<a class="back" href="/admin/alumnos">← Alumnos</a>
<div class="adm__head">
  <div><p class="eyebrow">Titular</p><h1 class="h1">{{ $person->displayName() }}</h1></div>
  <a class="btn btn--sm" href="/admin/alumnos/nuevo?titular={{ $person->id }}">+ Añadir alumno</a>
</div>
<div class="adm__grid">
  <div>
    <section class="card">
      <h2 class="h3">Alumnos a su cargo</h2>
      @foreach ($person->students as $s)
        <div class="row row--between" style="padding:.45rem 0;border-bottom:1px solid var(--line)">
          <div><a href="/admin/alumnos/{{ $s->id }}"><strong>{{ $s->fullName() }}</strong></a><br><small class="muted">{{ modality_label($s->modality) }} · {{ $s->level?->name ?? 'Sin nivel' }}{{ $s->subscription ? ' · '.$s->subscription->planLabel().' · '.money($s->subscription->amount_cents) : '' }}</small></div>
          <span class="tag tag--{{ $s->status }}">{{ $s->statusLabel() }}</span>
        </div>
      @endforeach
    </section>
    <section class="card">
      <h2 class="h3">Pagos</h2>
      <div class="tablewrap"><table class="table">
        <tbody>
          @forelse ($payments as $p)
            <tr><td>{{ fmt_date($p->paid_at ?? $p->created_at) }}<small>{{ $p->number }}</small></td><td><a href="/admin/pagos/{{ $p->id }}">{{ \Illuminate\Support\Str::limit($p->summary(), 60) }}</a></td><td><span class="tag tag--{{ $p->status }}">{{ $p->statusLabel() }}</span></td><td class="num">{{ money($p->amount_cents) }}</td></tr>
          @empty
            <tr><td class="muted">Sin pagos.</td></tr>
          @endforelse
        </tbody>
      </table></div>
    </section>
  </div>
  <section class="card">
    <h2 class="h3">Datos</h2>
    <form method="post" action="/admin/titulares/{{ $person->id }}">
      @csrf
      <label class="field"><span>Email</span><input type="email" name="email" value="{{ $person->email }}" required></label>
      <label class="field"><span>Nombre</span><input type="text" name="name" value="{{ $person->name }}" required></label>
      <label class="field"><span>Teléfono</span><input type="text" name="phone" value="{{ $person->phone }}"></label>
      <label class="field"><span>DNI / NIE</span><input type="text" name="tax_id" value="{{ $person->tax_id }}"></label>
      <label class="field"><span>Dirección</span><input type="text" name="address" value="{{ $person->address }}"></label>
      <button class="btn btn--sm" type="submit">Guardar</button>
    </form>
    <p class="small mt">Tarjeta: <strong>{{ $person->cardLabel() }}</strong>{{ $person->card_exp ? ' · caduca '.$person->card_exp : '' }}</p>
    <p class="small muted">Último acceso: {{ fmt_date($person->last_login_at, true) }}</p>
  </section>
</div>
@endsection
