{{-- /coord/profil — mon nom et mon mot de passe. Téléphone et rôle : l'administrateur, dans Réglages › Équipe. --}}
@extends('layouts.app', ['bodyClass' => 'wide', 'brandHref' => '/coord'])

@section('title', 'Mon profil · FOTT')

@section('header')
  @include('office._header')
@endsection

@section('content')
      <h1>Mon profil</h1>
      @include('partials.flash')
        <section class="card"><h2>Mes infos</h2>
          <form method="post" action="/coord/profil" class="grid-form">@csrf
            <label>Prénom et nom<input name="name" value="{{ old('name', $staff->name) }}" required maxlength="120"></label>
            <button class="btn btn-sm btn-dark" type="submit">Enregistrer</button>
          </form>
          <p class="fine">Téléphone : {{ $staff->phone_display }} · Rôle : {{ $staff->role->label() }}. Pour les changer, voyez un administrateur.</p>
        </section>
        <section class="card"><h2>Mot de passe</h2>
          <form method="post" action="/coord/profil/mot-de-passe" class="grid-form">@csrf
            <label>Mot de passe actuel<input name="current_password" type="password" autocomplete="current-password" required maxlength="200"></label>
            <label>Nouveau mot de passe<input name="new_password" type="password" autocomplete="new-password" required minlength="{{ \App\Actions\ManageTeam::MIN_PASSWORD }}" maxlength="200"></label>
            <label>Retapez le nouveau<input name="new_password_confirmation" type="password" autocomplete="new-password" required maxlength="200"></label>
            <button class="btn btn-sm btn-dark" type="submit">Changer le mot de passe</button>
          </form>
          <p class="fine">{{ \App\Actions\ManageTeam::MIN_PASSWORD }} caractères minimum. Vos autres sessions seront déconnectées.</p>
        </section>
@endsection
