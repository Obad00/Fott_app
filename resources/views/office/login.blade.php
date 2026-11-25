{{-- /bureau — maquette : bur_login.html --}}
@extends('layouts.app', ['bodyClass' => 'narrow', 'brandHref' => '/'])

@section('title', 'Espace bureau · FOTT')

@section('content')
<section class="sheet"><p class="eyebrow">Bureau FOTT</p><h1>Connexion</h1>
      @include('partials.flash')
      <form method="post" action="/bureau" class="form">@csrf
        <div class="field @error('phone') bad @enderror"><label for="f-phone">Téléphone</label>
  <input id="f-phone" name="phone" type="tel" value="{{ old('phone') }}" autocomplete="username" inputmode="tel" required maxlength="120">
  </div>
        <div class="field"><label for="f-password">Mot de passe</label>
  <input id="f-password" name="password" type="password" value="" autocomplete="current-password" required maxlength="120">
  </div>
        <button class="btn btn-dark btn-xl" type="submit"><x-icon name="key" /><span>Entrer</span></button></form></section>
@endsection
