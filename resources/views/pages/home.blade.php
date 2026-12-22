{{-- Accueil = inscription. Maquette : docs/maquette/ecrans/pub_accueil.html (et pub_accueil_err.html pour les erreurs). --}}
@extends('layouts.app', ['bodyClass' => 'narrow home', 'brandHref' => '/'])

@section('title', 'Votre linge. Notre priorité. · FOTT')

@section('content')
      <div class="onb">
        <section class="onb-hero">
          <img class="hero-img" src="/images/linge.jpg" alt="Linge propre, plié" width="1200" height="800">
          <p class="eyebrow">Pressing à domicile · Dakar</p>
          <h1>Votre linge.<br><span>Notre priorité.</span></h1>
          <p class="lede">On récupère votre linge chez vous et on le rapporte lavé et repassé sous {{ $returnHours }} h.@if ($fromPrice) Dès {{ money($fromPrice) }} FCFA par mois.@endif</p>
        </section>
        <section class="onb-form" id="abonnement">
          @include('partials.flash')
          <form method="post" action="/abonnement" class="form" data-signup novalidate>
            @csrf
            <fieldset class="block"><legend><span class="n">1</span>Choisissez votre formule</legend>
              <div class="switch" role="radiogroup" aria-label="Durée">
                <label><input type="radio" name="periodicity" value="mensuel" @checked(old('periodicity', 'mensuel') === 'mensuel')><span>Par mois</span></label>
                <label><input type="radio" name="periodicity" value="annuel" @checked(old('periodicity') === 'annuel')><span>Par an <em>−{{ $annualDiscount }} %</em></span></label>
              </div>
              <div class="plans">@foreach ($plans as $plan)<label class="plan"><input type="radio" name="plan_id" value="{{ $plan->id }}" data-m="{{ $plan->monthly_price }}" data-a="{{ $plan->annual_price }}" @checked((int) old('plan_id', $plans->first()->id) === $plan->id)>
                <span class="plan-box"><span class="kg"><b>{{ $plan->quota_kg }}</b> kg<small>par mois</small></span>
                <span class="pname">{{ $plan->name }}<small>{{ $plan->cycles_included }} passage{{ $plan->cycles_included > 1 ? 's' : '' }}</small></span>
                <span class="price"><b class="pm">{{ money($plan->monthly_price) }}</b><b class="pa">{{ money($plan->annual_price) }}</b><small class="pm">FCFA / mois</small><small class="pa">FCFA / an</small></span></span></label>@endforeach</div>
              <p class="hint center">Lavé et repassé · Retour sous {{ $returnHours }} h · Le samedi ou le dimanche</p>
            </fieldset>
            <fieldset class="block"><legend><span class="n">2</span>Vos infos</legend>
              <div class="field @error('name') bad @enderror"><label for="f-name">Prénom et nom</label>
  <input id="f-name" name="name" type="text" value="{{ old('name') }}" autocomplete="name" required @error('name') aria-invalid="true" @enderror maxlength="120">
  </div>
              <div class="field @if ($errors->has('phone') || $errors->has('registered')) bad @endif"><label for="f-phone">Téléphone WhatsApp</label>
  <input id="f-phone" name="phone" type="tel" value="{{ old('phone') }}" placeholder="77 123 45 67" autocomplete="tel" inputmode="tel" required @if ($errors->has('phone') || $errors->has('registered')) aria-invalid="true" @endif maxlength="120">
  {{-- Écart V1 validé : pas de lien de paiement. --}}
  <p class="hint">FOTT vous contacte sur ce numéro.</p></div>
              <div class="field @error('password') bad @enderror"><label for="f-password">Mot de passe</label>
  <input id="f-password" name="password" type="password" value="" autocomplete="new-password" required minlength="{{ config('fott.client_password_min') }}" @error('password') aria-invalid="true" @enderror maxlength="200">
  <p class="hint">{{ config('fott.client_password_min') }} caractères minimum. Avec votre numéro, il sert à entrer dans votre espace.</p></div>
              <div class="field @error('password') bad @enderror"><label for="f-password2">Retapez le mot de passe</label>
  <input id="f-password2" name="password_confirmation" type="password" value="" autocomplete="new-password" required maxlength="200">
  </div>
              <fieldset class="tiles cols-3 tiles-sm @error('quartier') bad @enderror"><legend>Votre quartier</legend>
@foreach ($quartiers as $quartier)
    <label class="tile"><input type="radio" name="quartier" value="{{ $quartier->name }}" @checked(old('quartier') === $quartier->name) @if ($loop->first) required @endif>
    <span><b>{{ $quartier->name }}</b></span></label>
@endforeach
</fieldset>
              @if ($mainPhone)<p class="hint">Pas dans la liste ? Appelez le {{ phone_display($mainPhone) }}.</p>@endif
              <div class="field @error('address') bad @enderror"><label for="f-address">Adresse et repère</label>
  <input id="f-address" name="address" type="text" value="{{ old('address') }}" placeholder="Villa 12, près de la pharmacie" required @error('address') aria-invalid="true" @enderror maxlength="200">
  </div>
              <div class="field geo" data-geo-box>
    <input type="hidden" name="lat" value="{{ old('lat') }}"><input type="hidden" name="lng" value="{{ old('lng') }}">
    <button type="button" class="btn btn-soft btn-block" data-geo><x-icon name="pin" :size="20" /><span>Ajouter ma position</span></button>
    <p class="hint">Facultatif · aide le livreur à vous trouver.</p></div>
              <div class="field @error('partner_code') bad @enderror"><label for="f-partner">Code partenaire <small>(facultatif)</small></label>
  <input id="f-partner" name="partner_code" type="text" value="{{ old('partner_code') }}" autocomplete="off" autocapitalize="characters" spellcheck="false" @error('partner_code') aria-invalid="true" @enderror maxlength="20">
  <p class="hint">Un partenaire FOTT vous a donné un code ? Écrivez-le ici.</p></div>
            </fieldset>
            {{-- Paiement : Wave seulement (lien marchand sur /paiement). --}}
            <fieldset class="block"><legend><span class="n">3</span>Payer avec</legend>
              <div class="paybtns one"><span class="payopt wave static"><span>Wave</span></span></div>
            </fieldset>
            <button class="btn btn-primary btn-xl" type="submit" data-total><x-icon name="check" /><span>Je m’abonne</span></button>
            {{-- Paiement : lien marchand Wave sur /paiement, juste après l'inscription. --}}
            <p class="fine center">Ensuite, payez avec Wave : vous entrez dans votre espace dès que FOTT a reçu votre paiement. En continuant, vous acceptez les <a href="/conditions">conditions de FOTT</a>.</p>
          </form>
          <p class="again"><a href="/connexion">Déjà inscrit ? Me connecter</a></p>
          {{-- Écart V1 : « Devenir livreur » retiré (espace livreur en V2). --}}
          <footer class="foot">@foreach ($contactPhones as $tel)<a href="{{ phone_tel($tel) }}"><x-icon name="phone" :size="16" /> {{ phone_display($tel) }}</a>@endforeach</footer>
        </section>
      </div>
@endsection
