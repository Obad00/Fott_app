{{--
    /client — l'écran change selon l'état. Maquette : cli_apayer (adapté V1), cli_abonnee, cli_prevue…cli_livre.
    Paiement de l'abonnement : lien marchand Wave (config fott.wave_payment_url). Pas de « J’ai payé » : le bureau enregistre le paiement.
--}}
@php
    use App\Enums\SubscriptionStatus;
    use App\Support\Dates;

    $firstName = \Illuminate\Support\Str::before(trim($client->name), ' ') ?: $client->name;
    $plural = fn (int $n, string $word) => $n.' '.$word.($n > 1 ? 's' : '');
@endphp
@extends('layouts.app', ['bodyClass' => 'narrow', 'brandHref' => '/client', 'live' => '/client/etat', 'liveVersion' => $liveVersion])

@section('title', 'Mon espace · FOTT')

@section('content')
      <section class="hello"><h1>Bonjour {{ $firstName }}</h1>@if ($subscription)<p class="muted">{{ $subscription->plan->name }} · {{ $subscription->quota_kg }} kg · {{ $plural($subscription->cycles_included, 'passage') }} par mois</p>@endif</section>
      @include('partials.flash')
@if ($subscription?->status === SubscriptionStatus::Unpaid)
      <section class="card pay-card">
      <p class="eyebrow">Dernière étape</p>
      <h2>Payez <span class="amount">{{ money($subscription->price) }} FCFA</span></h2>
      <p class="muted">{{ $subscription->plan->name }} · {{ $subscription->periodicity === \App\Enums\Periodicity::Annual ? 'par an' : 'par mois' }}</p>
      <a class="btn btn-primary btn-block" href="{{ config('fott.wave_payment_url') }}" rel="noopener" target="_blank"><x-icon name="cash" :size="20" /><span>Payer avec Wave</span></a>
      <p class="howto">Sur la page Wave, écrivez le montant : <b>{{ money($subscription->price) }} FCFA</b>. Cet écran se met à jour tout seul dès que FOTT a reçu votre paiement.</p>
    </section>
@endif
@foreach ($overdue as $p)
      {{-- Dépassement à payer (maquette cli_recupere, adaptée V1 : FOTT contacte le client). --}}
      <section class="card pay-card">
      <p class="eyebrow">À payer</p>
      <h2>Payez <span class="amount">{{ money($p->amount) }} FCFA</span></h2>
      <p class="muted">Dépassement de forfait · {{ $p->cycle?->overage_kg }} kg</p>
      <p class="wa-line"><x-icon name="chat" :size="20" /><span>FOTT vous contacte au <b>{{ $client->phone_display }}</b> pour finaliser le paiement.</span></p>
    </section>
@endforeach
@if (in_array($subscription?->status, [SubscriptionStatus::Expired, SubscriptionStatus::Paused, SubscriptionStatus::Cancelled, SubscriptionStatus::NoFollowUp, null], true))
      <section class="card state"><x-icon name="alert" :size="28" /><div>
        @if ($subscription?->status === SubscriptionStatus::Paused)<h2>Abonnement en pause</h2><p>Les collectes reprendront quand FOTT relancera votre abonnement.</p>
        @elseif ($subscription?->status === SubscriptionStatus::Expired)<h2>Abonnement terminé</h2><p>Votre abonnement est arrivé à son terme. FOTT vous contacte pour le renouveler.</p>
        @else<h2>Pas d’abonnement en cours</h2><p>Appelez FOTT pour reprendre un abonnement.</p>@endif
      </div></section>
@endif
@foreach ($openCycles as $cycle)
      @include('client._track', ['cycle' => $cycle])
@endforeach
@if ($lastDelivered)
      @include('client._track', ['cycle' => $lastDelivered])
@endif
@if ($canRequest)
      <a class="btn btn-primary btn-xl main-cta" href="/client/collecte"><x-icon name="bag" :size="24" /><span>Demander une collecte</span></a>
@endif
@if ($period && $usage)
      <section class="card forfait">
        <div class="tc-head"><p class="eyebrow">Ce mois-ci</p><span class="ref">Payé jusqu’au {{ Dates::short($paidUntil ?? $subscription->ends_on) }}</span></div>
        <div class="gauge"><span><x-icon name="scale" :size="20" /> Kilos</span><progress max="{{ $subscription->quota_kg }}" value="{{ min($usage['kg'], $subscription->quota_kg) }}"></progress><b>{{ $usage['kg'] }} kg sur {{ $subscription->quota_kg }}</b></div>
        <div class="gauge"><span><x-icon name="truck" :size="20" /> Passages</span><span class="dots">@for ($i = 0; $i < $subscription->cycles_included; $i++)<i class="{{ $i < $usage['cycles'] ? 'on' : '' }}"></i>@endfor</span><b>{{ $usage['cycles'] }} sur {{ $subscription->cycles_included }}</b></div>
        <p class="fine">Les kilos non utilisés ne passent pas au mois suivant.</p>
      </section>
@endif
      <section class="card help">
        <p class="eyebrow">Besoin d’aide ?</p>
        <div class="row2">@if ($contactPhone)<a class="btn btn-soft" href="{{ phone_tel($contactPhone) }}"><x-icon name="phone" :size="20" /><span>Appeler</span></a>@endif @if ($whatsapp)<a class="btn btn-soft" href="{{ \App\Support\Phone::whatsappLink($whatsapp) }}" rel="noopener"><x-icon name="chat" :size="20" /><span>WhatsApp</span></a>@endif</div>
        <details class="more"><summary><x-icon name="alert" :size="20" /> Signaler un problème</summary>
          <div class="probs">@foreach ([['linge_manquant_abime', 'shirt', 'Linge manquant ou abîmé'], ['retard', 'clock', 'C’est en retard'], ['autre', 'question', 'Autre problème']] as [$value, $icon, $label])<form method="post" action="/client/probleme" data-confirm="Signaler : {{ $label }} ?">@csrf<input type="hidden" name="category" value="{{ $value }}"><button type="submit" class="btn btn-ghost btn-block"><x-icon :name="$icon" :size="20" /><span>{{ $label }}</span></button></form>@endforeach</div>
        </details>
        <details class="more" id="infos" @if ($errors->hasAny(['name', 'quartier', 'address'])) open @endif><summary><x-icon name="user" :size="20" /> Mes infos</summary>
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
            <p class="muted small">Téléphone : {{ $client->phone_display }}</p>
            <button class="btn btn-dark btn-block" type="submit"><x-icon name="check" :size="20" /><span>Enregistrer</span></button>
          </form>
          <form method="post" action="/deconnexion">@csrf<button type="submit" class="link small"><x-icon name="logout" :size="16" /> Se déconnecter de ce téléphone</button></form>
        </details>
      </section>
@endsection
