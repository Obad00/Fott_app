{{--
    /coord — « Aujourd’hui ». Maquette : bur_auj_1, bur_auj_recu, bur_auj_2, bur_auj_4.
    Écarts V1 (docs/ecarts-maquette.md) : « J’ai payé » → « Nouveaux inscrits à encaisser » ; ajout des cartes
    « Codes de connexion » et « Abonnements à renouveler » ; pas de « Nouveaux livreurs » (V2).
--}}
@php
    use App\Support\Dates;
    $planLine = fn ($sub) => $sub->plan->name.' ('.($sub->periodicity === \App\Enums\Periodicity::Annual ? 'an' : 'mois').')';
@endphp
@extends('layouts.app', ['bodyClass' => 'wide', 'brandHref' => '/coord', 'live' => '/coord/etat', 'liveVersion' => $liveVersion])

@section('title', ($todo > 0 ? '('.$todo.') ' : '').'Aujourd’hui · FOTT')

@section('header')
  @include('office._header')
@endsection

@section('content')
      @include('partials.flash')
      <div class="page-head"><div><p class="eyebrow">{{ Dates::long(now()) }}</p><h1>Aujourd’hui</h1></div>
        @if ($missingSetup)<div class="note warn" id="reglages-a-completer"><x-icon name="alert" /><p>Réglages à compléter : {{ implode(', ', $missingSetup) }}. <a href="/coord/reglages">Ouvrir les Réglages</a></p></div>@endif
        <div class="kpis"><a class="kpi" href="/coord/clients"><b>{{ $kpis['subscribers'] }}</b><span>Abonnés</span></a><a class="kpi" href="/coord/suivi"><b>{{ $kpis['inProgress'] }}</b><span>Linge en cours</span></a><a class="kpi" href="/coord/suivi?etape=planifie"><b>{{ $kpis['weekend'] }}</b><span>Collectes ce week-end</span></a></div></div>

@if ($codes->isNotEmpty())
      <section class="card todo" id="codes"><h2><x-icon name="chat" /> Codes de connexion <span class="count">{{ $codes->count() }}</span></h2>
        <p class="fine">Appelez ce numéro et donnez le code. Ne le donnez jamais à quelqu’un qui vous appelle.</p>
        <ul class="rows">@foreach ($codes as ['code' => $code, 'client' => $owner])<li class="row">
          <div class="who">@if ($owner)<a href="/coord/client/{{ $owner->id }}"><b>{{ $owner->name }}</b></a>@else<b>Client</b>@endif<small>{{ phone_display($code->phone) }}</small></div>
          <div class="what"><b>{{ trim(chunk_split((string) $code->codeForStaff(auth('staff')->user()), 3, ' ')) }}</b><small>valable jusqu’à {{ Dates::time($code->expires_at) }}</small></div>
          <div class="acts"><a class="btn btn-sm btn-soft" href="{{ phone_tel($code->phone) }}"><x-icon name="phone" :size="18" /> Appeler</a></div></li>@endforeach</ul>
      </section>
@endif

@if ($incidents->isNotEmpty())
      <section class="card todo" id="problemes"><h2><x-icon name="alert" /> Problèmes signalés <span class="count">{{ $incidents->count() }}</span></h2><ul class="rows">@foreach ($incidents as $incident)<li class="row">
        <div class="who"><b>{{ $incident->category->label() }}</b><small>@if ($incident->client)<a href="/coord/client/{{ $incident->client_id }}">{{ $incident->client->name }}</a>@endif · signalé par {{ $incident->reported_by_type === \App\Enums\ActorType::Client ? 'le client' : 'le bureau' }} · {{ Dates::when($incident->created_at) }}@if ($incident->description) · {{ $incident->description }}@endif</small></div>
        <div class="what"><div class="inl">@if ($incident->client)<a class="btn btn-sm btn-soft" href="{{ phone_tel($incident->client->phone) }}"><x-icon name="phone" :size="18" /> Client</a>@endif @if ($incident->cycle_id)<a class="btn btn-sm btn-soft" href="/coord/cycle/{{ $incident->cycle_id }}">Passage</a>@endif</div></div>
        <div class="acts"><form method="post" action="/coord/incident/{{ $incident->id }}/resoudre" class="inl">@csrf
          @if ($incident->category === \App\Enums\IncidentCategory::Refused && $incident->cycle_id)<select name="choice" required aria-label="Suite donnée au dépassement"><option value="">Que décide-t-on ?</option>@foreach (\App\Actions\ResolveIncident::CHOICES as $value => $label)<option value="{{ $value }}">{{ $label }}</option>@endforeach</select>@endif
          <input name="resolution" placeholder="Ce qui a été fait" required aria-label="Résolution"><button class="btn btn-sm btn-primary" type="submit">Résolu</button></form></div></li>@endforeach</ul></section>
@endif

@if ($toConfirm->isNotEmpty())
      <section class="card todo" id="a-confirmer"><h2><x-icon name="phone" /> Livraisons à confirmer par appel <span class="count">{{ $toConfirm->count() }}</span></h2><ul class="rows">@foreach ($toConfirm as $cycle)<li class="row">
        <div class="who"><a href="/coord/client/{{ $cycle->client_id }}"><b>{{ $cycle->client->name }}</b></a><small>Déposé {{ Dates::when($cycle->dropped_off_at ?? $cycle->updated_at) }}@if ($cycle->call_result === \App\Enums\CallResult::NoAnswer) · pas de réponse {{ Dates::when($cycle->called_at) }}, rappeler @endif</small></div>
        <div class="what"><a class="btn btn-sm btn-soft" href="{{ phone_tel($cycle->client->phone) }}"><x-icon name="phone" :size="18" /> {{ $cycle->client->phone_display }}</a></div>
        <div class="acts"><form method="post" action="/coord/cycle/{{ $cycle->id }}/appel" class="inl">@csrf
          <button class="btn btn-sm btn-primary" name="outcome" value="confirme" type="submit">Confirmé</button><button class="btn btn-sm btn-ghost" name="outcome" value="pas_de_reponse" type="submit">Pas de réponse</button><button class="btn btn-sm btn-bad" name="outcome" value="conteste" type="submit">Il conteste</button></form></div></li>@endforeach</ul></section>
@endif

@if ($unpaid->isNotEmpty() || $paidToday->isNotEmpty())
      <section class="card todo paid-block" id="a-encaisser"><h2><x-icon name="cash" /> Nouveaux inscrits à encaisser @if ($unpaid->isNotEmpty())<span class="count">{{ $unpaid->count() }}</span>@endif</h2>
  @if ($unpaid->isNotEmpty())
        <p class="fine">Du plus ancien au plus récent. Appelez-les pour le paiement, puis « Reçu » : l’abonnement démarre et l’espace du client se met à jour tout seul.</p>
        <ul class="rows">@foreach ($unpaid as $sub)<li class="row">
          <div class="who"><a href="/coord/client/{{ $sub->client_id }}"><b>{{ $sub->client->name }}</b></a><small>{{ $sub->client->phone_display }} · {{ $planLine($sub) }}</small></div>
          <div class="what"><b>{{ money($sub->price) }} FCFA</b><small>{{ $sub->preferred_method?->label() }} · inscrit {{ Dates::daysAgo($sub->created_at) }}</small></div>
          <div class="acts"><a class="btn btn-sm btn-soft" href="{{ phone_tel($sub->client->phone) }}"><x-icon name="phone" :size="18" /> Appeler</a>
            <form method="post" action="/coord/client/{{ $sub->client_id }}/paiement" class="inl">@csrf<input type="hidden" name="subscription_id" value="{{ $sub->id }}">
              <input name="amount" value="{{ $sub->price }}" inputmode="numeric" required aria-label="Montant reçu (FCFA)">
              <select name="method" required aria-label="Moyen de paiement">@foreach ($methods as $m)<option value="{{ $m->value }}" @selected($sub->preferred_method === $m)>{{ $m->label() }}</option>@endforeach</select>
              <input name="reference" placeholder="Réf. (facultatif)" aria-label="Référence du paiement" maxlength="80">
              <button class="btn btn-sm btn-primary" type="submit"><x-icon name="check" :size="18" /> Reçu</button></form></div></li>@endforeach</ul>
  @endif
  @if ($paidToday->isNotEmpty())
        <p class="sub-h"><x-icon name="check" :size="18" /> Payés aujourd’hui</p><ul class="rows paid">@foreach ($paidToday as $p)<li class="row">
          <div class="who"><a href="/coord/client/{{ $p->client_id }}"><b>{{ $p->client->name }}</b></a><small>{{ $p->client->phone_display }}@if ($p->subscription) · {{ $planLine($p->subscription) }}@endif</small></div>
          <div class="what"><b>{{ money($p->amount) }} FCFA</b><small>{{ $p->method?->label() }} · {{ Dates::time($p->paid_at) }}</small></div>
          <div class="acts"><span class="pill pill-ok"><x-icon name="check" :size="16" />Vérifié par {{ \Illuminate\Support\Str::before($p->verifier?->name ?? 'le bureau', ' ') }}</span></div></li>@endforeach</ul>
  @endif
      </section>
@endif

@if ($overages->isNotEmpty())
      <section class="card todo" id="depassements"><h2><x-icon name="scale" /> Dépassements à encaisser <span class="count">{{ $overages->count() }}</span></h2><ul class="rows">@foreach ($overages as $p)<li class="row">
        <div class="who"><a href="/coord/client/{{ $p->client_id }}"><b>{{ $p->client->name }}</b></a><small>{{ $p->client->phone_display }} · <a href="/coord/cycle/{{ $p->cycle_id }}">{{ $p->cycle?->reference }}</a> · {{ $p->cycle?->overage_kg }} kg en plus</small></div>
        <div class="what"><b>{{ money($p->amount) }} FCFA</b><small>dépassement · {{ Dates::daysAgo($p->created_at) }}</small></div>
        <div class="acts"><a class="btn btn-sm btn-soft" href="{{ phone_tel($p->client->phone) }}"><x-icon name="phone" :size="18" /> Appeler</a>
          <form method="post" action="/coord/paiement/{{ $p->id }}/recu" class="inl">@csrf
            <input name="amount" value="{{ $p->amount }}" inputmode="numeric" required aria-label="Montant reçu (FCFA)">
            <select name="method" required aria-label="Moyen de paiement">@foreach ($methods as $m)<option value="{{ $m->value }}">{{ $m->label() }}</option>@endforeach</select>
            <input name="reference" placeholder="Réf. (facultatif)" aria-label="Référence du paiement" maxlength="80">
            <button class="btn btn-sm btn-primary" type="submit"><x-icon name="check" :size="18" /> Reçu</button></form></div></li>@endforeach</ul></section>
@endif

@if ($renewals->isNotEmpty())
      <section class="card todo" id="renouvellements"><h2><x-icon name="refresh" /> Abonnements à renouveler <span class="count">{{ $renewals->count() }}</span></h2>
        <p class="fine">Encore actif : le nouvel abonnement commence le lendemain de « payé jusqu’au ». Déjà terminé : il commence le jour du paiement.</p>
        <ul class="rows">@foreach ($renewals as $sub)<li class="row">
          <div class="who"><a href="/coord/client/{{ $sub->client_id }}"><b>{{ $sub->client->name }}</b></a><small>{{ $sub->client->phone_display }} · {{ $planLine($sub) }}</small></div>
          <div class="what">@if ($sub->ends_on->lt(today()))<b>Terminé le {{ Dates::short($sub->ends_on) }}</b>@else<b>Se termine le {{ Dates::short($sub->ends_on) }}</b>@endif<small>Payé jusqu’au {{ Dates::short($sub->ends_on) }}</small></div>
          <div class="acts"><a class="btn btn-sm btn-soft" href="{{ phone_tel($sub->client->phone) }}"><x-icon name="phone" :size="18" /> Appeler</a>
            <details class="inl-more"><summary class="btn btn-sm btn-ghost">Renouveler</summary>
            <form method="post" action="/coord/client/{{ $sub->client_id }}/paiement" class="inl">@csrf
              <select name="offer" required aria-label="Formule et durée">@foreach ($renewOffers as $value => $label)<option value="{{ $value }}" @selected($value === $sub->plan_id.'|'.$sub->periodicity->value)>{{ $label }}</option>@endforeach</select>
              <input name="amount" value="{{ $sub->plan->priceFor($sub->periodicity) }}" inputmode="numeric" required aria-label="Montant reçu (FCFA)">
              <select name="method" required aria-label="Moyen de paiement">@foreach ($methods as $m)<option value="{{ $m->value }}" @selected($sub->preferred_method === $m)>{{ $m->label() }}</option>@endforeach</select>
              <input name="reference" placeholder="Réf. (facultatif)" aria-label="Référence du paiement" maxlength="80">
              <button class="btn btn-sm btn-primary" type="submit"><x-icon name="check" :size="18" /> Reçu</button></form></details></div></li>@endforeach</ul>
      </section>
@endif

@if ($toAssign->isNotEmpty())
      <section class="card todo" id="a-attribuer"><h2><x-icon name="user" /> Collectes à attribuer <span class="count">{{ $toAssign->count() }}</span></h2>
  @if ($toAssign->count() > 1)
        <form method="post" action="/coord/collectes/attribuer" class="inl assign-all">@csrf @foreach ($toAssign as $cycle)<input type="hidden" name="ids[]" value="{{ $cycle->id }}">@endforeach
          <span class="muted">Tout donner à</span><select name="livreur_id" required aria-label="Livreur pour toutes les collectes"><option value="">Choisir le livreur</option>@foreach ($couriers as $c)<option value="{{ $c->id }}">{{ $c->name }}</option>@endforeach</select><button class="btn btn-sm btn-primary" type="submit"><x-icon name="check" :size="18" /> Attribuer les {{ $toAssign->count() }}</button></form>
  @endif
        <ul class="rows">@foreach ($toAssign as $cycle)<li class="row">
        <div class="who"><a href="/coord/client/{{ $cycle->client_id }}"><b>{{ $cycle->client->name }}</b></a><small>{{ $cycle->client->quartier?->name }} · {{ $cycle->client->address }}</small></div>
        <div class="what"><b>{{ Dates::short($cycle->pickup_date) }}</b><small>{{ $cycle->slot->label() }} · {{ $cycle->slot->hours() }}</small></div>
        <div class="acts"><form method="post" action="/coord/cycle/{{ $cycle->id }}/livreur" class="inl">@csrf<select name="livreur_id" required aria-label="Livreur"><option value="">Choisir le livreur</option>@foreach ($couriers as $c)<option value="{{ $c->id }}">{{ $c->name }}</option>@endforeach</select><button class="btn btn-sm btn-dark" type="submit">OK</button></form></div></li>@endforeach</ul></section>
@endif

@if ($todo === 0)
      <section class="card state ok"><x-icon name="check" :size="28" /><div><h2>Rien à faire</h2><p>Tout est à jour. Cette page se met à jour toute seule.</p></div></section>
@endif
@endsection
