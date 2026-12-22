{{-- /client/profil — mes infos et mon mot de passe. Le téléphone (identifiant de connexion) se change en appelant FOTT. --}}
@extends('layouts.app', ['bodyClass' => 'narrow', 'brandHref' => '/client', 'back' => '/client'])

@section('title', 'Mon profil · FOTT')

@section('content')
      <section class="hello"><h1>Mon profil</h1><p class="muted">Téléphone : {{ $client->phone_display }}</p></section>
      @include('partials.flash')
      <section class="card" id="infos">
        <p class="eyebrow">Mes infos</p>
        <form method="post" action="/client/infos" class="form">@csrf
            <div class="field @error('name') bad @enderror"><label for="f-name">Prénom et nom</label>
  <input id="f-name" name="name" type="text" value="{{ old('name', $client->name) }}" required maxlength="120">
  </div>
            <div class="field @error('quartier') bad @enderror"><label for="f-quartier">Quartier</label>
  <select id="f-quartier" name="quartier" required><option value="">Choisir</option>@foreach ($quartiers as $q)<option value="{{ $q->name }}" @selected(old('quartier', $client->quartier?->name) === $q->name)>{{ $q->name }}</option>@endforeach</select></div>
            <div class="field @error('address') bad @enderror"><label for="f-address">Adresse et repère</label>
  <input id="f-address" name="address" type="text" value="{{ old('address', $client->address) }}" required maxlength="200">
  </div>
            <div class="field geo" data-geo-box>
    <input type="hidden" name="lat" value="{{ $client->lat }}"><input type="hidden" name="lng" value="{{ $client->lng }}">
    <button type="button" class="btn btn-soft btn-block {{ $client->lat ? 'is-ok' : '' }}" data-geo><x-icon name="pin" :size="20" /><span>{{ $client->lat ? 'Position ajoutée' : 'Ajouter ma position' }}</span></button>
    <p class="hint">Facultatif · aide le livreur à vous trouver.</p></div>
            <button class="btn btn-dark btn-block" type="submit"><x-icon name="check" :size="20" /><span>Enregistrer</span></button>
          </form>
      </section>
      <section class="card" id="mot-de-passe">
        <p class="eyebrow">Mot de passe</p>
        <form method="post" action="/client/profil/mot-de-passe" class="form">@csrf
@if ($client->password)
          <div class="field @error('current_password') bad @enderror"><label for="f-current">Mot de passe actuel</label>
  <input id="f-current" name="current_password" type="password" value="" autocomplete="current-password" required maxlength="200">
  </div>
@endif
          <div class="field @error('new_password') bad @enderror"><label for="f-new">Nouveau mot de passe</label>
  <input id="f-new" name="new_password" type="password" value="" autocomplete="new-password" required minlength="{{ config('fott.client_password_min') }}" maxlength="200">
  <p class="hint">{{ config('fott.client_password_min') }} caractères minimum.</p></div>
          <div class="field @error('new_password') bad @enderror"><label for="f-new2">Retapez le nouveau mot de passe</label>
  <input id="f-new2" name="new_password_confirmation" type="password" value="" autocomplete="new-password" required maxlength="200">
  </div>
          <button class="btn btn-dark btn-block" type="submit"><x-icon name="key" :size="20" /><span>Changer le mot de passe</span></button>
        </form>
        <p class="fine">Vos autres téléphones devront se reconnecter.</p>
      </section>
      <form method="post" action="/deconnexion">@csrf<button type="submit" class="link small"><x-icon name="logout" :size="16" /> Se déconnecter de ce téléphone</button></form>
@endsection
