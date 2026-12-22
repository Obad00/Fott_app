{{-- /paiement — après l'inscription (ou une connexion avant paiement) : montant et lien marchand Wave. --}}
@extends('layouts.app', ['bodyClass' => 'narrow', 'brandHref' => '/'])

@section('title', 'Paiement · FOTT')

@section('content')
      <section class="sheet">
        <p class="eyebrow">Dernière étape</p>
        @include('partials.flash')
@if ($subscription)
        <h1>Payez <span class="amount">{{ money($subscription->price) }} FCFA</span></h1>
        <p class="muted">{{ $subscription->plan->name }} · {{ $subscription->periodicity === \App\Enums\Periodicity::Annual ? 'par an' : 'par mois' }}</p>
        <a class="btn btn-primary btn-xl" href="{{ $waveUrl }}" rel="noopener" target="_blank"><x-icon name="cash" /><span>Payer avec Wave</span></a>
        <p class="hint center">Sur la page Wave, écrivez le montant : <b>{{ money($subscription->price) }} FCFA</b>.</p>
        @if ($subscription->preferred_method === \App\Enums\PaymentMethod::OrangeMoney && $paymentNumber)
        <p class="howto">Avec Orange Money : envoyez {{ money($subscription->price) }} FCFA au <b>{{ phone_display($paymentNumber) }}</b>.</p>
        @endif
        <div class="note"><x-icon name="hourglass" /><p>Dès que FOTT a reçu votre paiement, connectez-vous avec votre numéro <b>{{ $client->phone_display }}</b> et votre mot de passe.</p></div>
@else
        <h1>Paiement</h1>
        <div class="note"><x-icon name="alert" /><p>Aucun abonnement à payer pour le moment.@if ($mainPhone) Appelez le {{ phone_display($mainPhone) }}.@endif</p></div>
@endif
        <a class="btn btn-soft btn-block" href="/connexion"><x-icon name="key" :size="20" /><span>Me connecter</span></a>
        @if ($mainPhone)<p class="fine center">Une question ? Appelez le {{ phone_display($mainPhone) }}.</p>@endif
      </section>
@endsection
