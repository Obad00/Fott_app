{{-- /coord/partenaires — partenaires apporteurs de clients (Administrateur seulement). Code généré à l'ajout. --}}
@extends('layouts.app', ['bodyClass' => 'wide', 'brandHref' => '/coord'])

@section('title', 'Partenaires · FOTT')

@section('header')
  @include('office._header')
@endsection

@section('content')
      @include('partials.flash')
      <div class="page-head"><div><p class="eyebrow">Administrateur</p><h1>Partenaires</h1></div></div>
        <section class="card"><h2>Liste</h2>@if ($partners->isEmpty())<p class="fine">Aucun partenaire pour le moment.</p>@else<ul class="rows">@foreach ($partners as $p)<li class="row">
          <div class="who"><b>{{ $p->name }}</b><small>Code <b>{{ $p->code }}</b>@if ($p->phone) · {{ $p->phone_display }}@endif · <a href="/coord/clients?vue=tous&amp;partenaire={{ $p->id }}">{{ $p->clients_count }} client{{ $p->clients_count > 1 ? 's' : '' }}</a></small></div><div class="acts"><span class="pill {{ $p->active ? 'pill-ok' : 'pill-muted' }}">{{ $p->active ? 'Actif' : 'Inactif' }}</span></div>
          <details class="edit"><summary><x-icon name="gear" :size="18" /> Modifier</summary><form method="post" action="/coord/partenaires/{{ $p->id }}" class="grid-form">@csrf
            <label>Nom<input name="name" value="{{ $p->name }}" required maxlength="120"></label>
            <label>Téléphone<input name="phone" value="{{ $p->phone ? substr($p->phone, 3) : '' }}" inputmode="tel"></label><label class="chk"><input type="checkbox" name="active" value="1" @checked($p->active)> Actif</label>
            <button class="btn btn-sm btn-dark" type="submit">Enregistrer</button></form></details></li>@endforeach</ul>@endif
          <details class="edit"><summary><x-icon name="gear" :size="18" /> Ajouter un partenaire</summary><form method="post" action="/coord/partenaires" class="grid-form">@csrf
            <label>Nom<input name="name" required maxlength="120"></label><label>Téléphone<input name="phone" inputmode="tel"></label><button class="btn btn-sm btn-dark" type="submit">Ajouter</button></form></details>
          <p class="fine">Le code est créé automatiquement à l’ajout. Le client l’écrit à l’inscription (facultatif) : on sait ainsi quel partenaire l’a amené.</p></section>
@endsection
