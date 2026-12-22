{{-- /connexion — client : téléphone + mot de passe (le code à 6 chiffres est désactivé pour l'instant). --}}
@extends('layouts.app', ['bodyClass' => 'narrow', 'brandHref' => '/', 'back' => '/'])

@section('title', 'Me connecter · FOTT')

@section('content')
      <section class="sheet">
        <p class="eyebrow">Déjà inscrit</p>
        <h1>Me connecter</h1>
        @include('partials.flash')
        <form method="post" action="/connexion" class="form">@csrf
          <div class="field @error('phone') bad @enderror"><label for="f-phone">Votre téléphone</label>
  <input id="f-phone" name="phone" type="tel" value="{{ old('phone') }}" placeholder="77 123 45 67" autocomplete="username" inputmode="tel" required @error('phone') aria-invalid="true" @enderror maxlength="120">
  </div>
          <div class="field @error('password') bad @enderror"><label for="f-password">Mot de passe</label>
  <input id="f-password" name="password" type="password" value="" autocomplete="current-password" required maxlength="200">
  </div>
          <button class="btn btn-primary btn-xl" type="submit"><x-icon name="key" /><span>Entrer</span></button></form>
        @if ($mainPhone)<p class="fine center">Mot de passe oublié ? Appelez le {{ phone_display($mainPhone) }}.</p>@endif
        <p class="again"><a href="/">Pas encore inscrit ? Je m’abonne</a></p>
      </section>
@endsection
