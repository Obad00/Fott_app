{{-- /coord/livreurs — maquette bur_livreurs. Ajouts V1 : « Ajouter un livreur », « Réactiver ». --}}
@extends('layouts.app', ['bodyClass' => 'wide', 'brandHref' => '/coord'])

@section('title', 'Livreurs · FOTT')

@section('header')
  @include('office._header')
@endsection

@section('content')
      @include('partials.flash')
      <div class="page-head"><div><p class="eyebrow">{{ $couriers->count() }} livreur{{ $couriers->count() > 1 ? 's' : '' }}</p><h1>Livreurs</h1></div></div>
      <div class="table"><table><thead><tr><th>Livreur</th><th>Téléphone</th><th>Transport</th><th>Statut</th><th>Linge en cours</th><th></th></tr></thead><tbody>
      @foreach ($couriers as $c)<tr><td><b>{{ $c->name }}</b><small>{{ $c->quartier?->name }}</small></td><td class="nw" data-label="Téléphone"><a href="{{ phone_tel($c->phone) }}">{{ $c->phone_display }}</a></td><td data-label="Transport">{{ $c->transport->label() }}</td>
        <td data-label="Statut"><span class="pill {{ $c->status === \App\Enums\CourierStatus::Active ? 'pill-ok' : 'pill-muted' }}">{{ $c->status->label() }}</span></td><td data-label="Linge en cours">{{ $c->open_count }}</td>
        <td>@if ($c->status === \App\Enums\CourierStatus::Active)<form method="post" action="/coord/livreur/{{ $c->id }}/statut" class="inl">@csrf<input type="hidden" name="status" value="desactive"><input name="reason" placeholder="Motif" required aria-label="Motif"><button class="btn btn-sm btn-ghost" type="submit">Désactiver</button></form>@else<form method="post" action="/coord/livreur/{{ $c->id }}/statut" class="inl">@csrf<input type="hidden" name="status" value="actif"><button class="btn btn-sm btn-soft" type="submit">Réactiver</button></form>@endif</td></tr>@endforeach
      </tbody></table></div>
      <section class="card mt"><details class="edit"><summary><x-icon name="gear" :size="18" /> Ajouter un livreur</summary><form method="post" action="/coord/livreurs" class="grid-form">@csrf
        <label>Prénom et nom<input name="name" value="{{ old('name') }}" required maxlength="120"></label><label>Téléphone<input name="phone" value="{{ old('phone') }}" required inputmode="tel"></label>
        <label>Quartier<select name="quartier_id"><option value="">—</option>@foreach ($quartiers as $q)<option value="{{ $q->id }}">{{ $q->name }}</option>@endforeach</select></label>
        <label>Transport<select name="transport" required>@foreach (\App\Enums\Transport::cases() as $t)<option value="{{ $t->value }}">{{ $t->label() }}</option>@endforeach</select></label>
        <button class="btn btn-sm btn-dark" type="submit">Ajouter</button></form></details></section>
@endsection
