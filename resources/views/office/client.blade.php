{{--
    /coord/client/{id} — maquette bur_fiche. Ajouts V1 : code de connexion en attente, paiement depuis la fiche,
    pause / reprise / résiliation / « Classer sans suite » (motif), correction de la date de fin (motif).
--}}
@php use App\Support\Dates; use App\Enums\SubscriptionStatus; @endphp
@extends('layouts.app', ['bodyClass' => 'wide', 'brandHref' => '/coord'])

@section('title', $client->name.' · FOTT')

@section('header')
  @include('office._header')
@endsection

@section('content')
      @include('partials.flash')
      <a class="backlink" href="/coord/clients"><x-icon name="back" :size="18" /> Clients</a>
      <div class="page-head"><div><p class="eyebrow">Client depuis le {{ Dates::short($client->created_at) }}</p><h1>{{ $client->name }}</h1></div>
        <div class="row2"><a class="btn btn-sm btn-soft" href="{{ phone_tel($client->phone) }}"><x-icon name="phone" :size="18" /> {{ $client->phone_display }}</a><a class="btn btn-sm btn-wa" href="{{ \App\Support\Phone::whatsappLink($client->phone) }}" target="_blank" rel="noopener"><x-icon name="chat" :size="18" /> WhatsApp</a></div></div>
      <div class="cols"><div>
@if ($loginCode && ($shown = $loginCode->codeForStaff(auth('staff')->user())))
        <section class="card"><h2>Code de connexion</h2><p><b>{{ trim(chunk_split($shown, 3, ' ')) }}</b> · valable jusqu’à {{ Dates::time($loginCode->expires_at) }}</p><p class="fine">Appelez ce numéro et donnez le code. Ne le donnez jamais à quelqu’un qui vous appelle.</p></section>
@endif
        <section class="card"><h2>Connexion</h2><p class="fine">{{ $client->password ? 'Le client a un mot de passe.' : 'Pas encore de mot de passe : le client ne peut pas se connecter.' }} Il se connecte une fois un abonnement payé.</p>
          <details class="edit" @error('client_password') open @enderror><summary><x-icon name="key" :size="18" /> Donner un nouveau mot de passe</summary><form method="post" action="/coord/client/{{ $client->id }}/mot-de-passe" class="inl" data-confirm="Changer le mot de passe de ce client ?">@csrf<input name="client_password" type="text" autocomplete="off" minlength="{{ config('fott.client_password_min') }}" maxlength="200" required aria-label="Nouveau mot de passe" placeholder="{{ config('fott.client_password_min') }} caractères minimum"><button class="btn btn-sm btn-dark" type="submit">Changer</button></form></details></section>
        <section class="card"><h2>Adresse</h2><p>{{ $client->address }}, {{ $client->quartier?->name }}@if ($client->lat) · position GPS enregistrée @endif</p>@if ($client->partner)<p class="fine">Amené par le partenaire <b>{{ $client->partner->name }}</b> (code {{ $client->partner->code }}).</p>@endif</section>
        <section class="card"><h2>Abonnement</h2>
@forelse ($client->subscriptions as $sub)
          <div class="sub-row"><p><b>{{ $sub->plan->name }}</b> · {{ $sub->periodicity->value }} · {{ money($sub->price) }} FCFA @include('office._status_pill', ['status' => $sub->status])</p>
            <p class="small muted">{{ $sub->reference }}@if ($sub->starts_on) · du {{ Dates::short($sub->starts_on) }} au {{ Dates::short($sub->ends_on) }}@endif @if ($sub->preferred_method) · paiement préféré : {{ $sub->preferred_method->label() }}@endif</p>
            @php $options = \App\Actions\ChangeSubscriptionStatus::optionsFor($sub->status); @endphp
            @php $planned = $client->cycles->where('subscription_id', $sub->id)->where('step', \App\Enums\CycleStep::Planned); @endphp
            @if ($options)<form method="post" action="/coord/abonnement/{{ $sub->id }}/statut" class="inl" data-confirm="Confirmer ce changement d’abonnement ?">@csrf<select name="status" required aria-label="Action"><option value="">Choisir</option>@foreach ($options as $key => $label)<option value="{{ $key }}">{{ $label }}</option>@endforeach</select><input name="reason" placeholder="Motif" required aria-label="Motif"><button class="btn btn-sm btn-ghost" type="submit">OK</button>
              @if (isset($options['pause']) && $planned->isNotEmpty())<p class="fine">En cas de pause, collectes prévues : {{ $planned->map(fn ($c) => $c->reference.' ('.\App\Support\Dates::short($c->pickup_date).')')->implode(', ') }}.</p><label class="muted small"><input type="checkbox" name="cancel_planned" value="1" checked> Annuler ces collectes (passages rendus)</label>@endif
            </form>@endif
            @if ($sub->starts_on && ! in_array($sub->status, [SubscriptionStatus::Cancelled, SubscriptionStatus::NoFollowUp], true) && auth('staff')->user()->can('manage-settings'))<details class="edit"><summary><x-icon name="gear" :size="18" /> Corriger la date de fin</summary><form method="post" action="/coord/abonnement/{{ $sub->id }}/fin" class="inl">@csrf<input type="date" name="ends_on" value="{{ $sub->ends_on->toDateString() }}" required aria-label="Payé jusqu’au"><input name="reason" placeholder="Motif" required aria-label="Motif"><button class="btn btn-sm btn-dark" type="submit">Corriger</button></form></details>@endif
          </div>
@empty
          <p class="fine">Aucun abonnement.</p>
@endforelse
        </section>
        <section class="card"><h2>Enregistrer un paiement</h2>
@if ($unpaid)
          <form method="post" action="/coord/client/{{ $client->id }}/paiement" class="inl">@csrf<input type="hidden" name="subscription_id" value="{{ $unpaid->id }}">
            <input name="amount" value="{{ $unpaid->price }}" inputmode="numeric" required aria-label="Montant reçu (FCFA)">
            <select name="method" required aria-label="Moyen de paiement">@foreach ($methods as $m)<option value="{{ $m->value }}" @selected($unpaid->preferred_method === $m)>{{ $m->label() }}</option>@endforeach</select>
            <input name="reference" placeholder="Réf. (facultatif)" aria-label="Référence" maxlength="80"><button class="btn btn-sm btn-primary" type="submit"><x-icon name="check" :size="18" /> Reçu</button></form>
@elseif ($canRenew)
          <p class="fine">Renouvellement : encore actif → commence le lendemain de « payé jusqu’au » ; terminé → le jour du paiement.</p>
          <form method="post" action="/coord/client/{{ $client->id }}/paiement" class="inl">@csrf
            <select name="offer" required aria-label="Formule et durée">@foreach ($renewOffers as $value => $label)<option value="{{ $value }}">{{ $label }}</option>@endforeach</select>
            <input name="amount" inputmode="numeric" required aria-label="Montant reçu (FCFA)" placeholder="Montant">
            <select name="method" required aria-label="Moyen de paiement">@foreach ($methods as $m)<option value="{{ $m->value }}">{{ $m->label() }}</option>@endforeach</select>
            <input name="reference" placeholder="Réf. (facultatif)" aria-label="Référence" maxlength="80"><button class="btn btn-sm btn-primary" type="submit"><x-icon name="check" :size="18" /> Reçu</button></form>
@else
          <p class="fine">Abonnement déjà renouvelé.</p>
@endif
        </section>
        <section class="card"><h2>Paiements</h2>@if ($client->payments->isEmpty())<p class="fine">Aucun paiement.</p>@else<ul class="rows">@foreach ($client->payments as $p)<li class="row"><div class="who"><b>{{ money($p->amount) }} FCFA</b><small>{{ $p->type->label() }}@if ($p->method) · {{ $p->method->label() }}@endif @if ($p->transaction_ref) · {{ $p->transaction_ref }}@endif @if ($p->paid_at) · {{ Dates::short($p->paid_at) }}@endif · {{ $p->reference }}</small></div><span class="pill {{ match ($p->status) { \App\Enums\PaymentStatus::Received => 'pill-ok', \App\Enums\PaymentStatus::Due => 'pill-warn', default => 'pill-muted' } }}">{{ $p->status === \App\Enums\PaymentStatus::Received ? 'Payé' : $p->status->label() }}</span></li>@endforeach</ul>@endif</section>
      </div><div>
        <section class="card"><h2>Passages</h2>@if ($client->cycles->isEmpty())<p class="fine">Aucun passage.</p>@else<ul class="rows">@foreach ($client->cycles as $c)<li class="row"><div class="who"><a href="/coord/cycle/{{ $c->id }}"><b>{{ Dates::short($c->pickup_date) }}</b></a><small>{{ $c->reference }}@if ($c->weight_kg !== null) · {{ $c->weight_kg }} kg @endif</small></div><span class="pill {{ $c->step->pill() }}"><x-icon :name="$c->step->icon()" :size="16" />{{ $c->step->label() }}</span></li>@endforeach</ul>@endif</section>
        <section class="card"><h2>Journal</h2><ol class="log">@foreach ($logs as $log)<li>{{ Dates::when($log->created_at) }} · <b>{{ $log->action }}</b> · {{ $log->actorName() }}@if ($log->reason) · {{ $log->reason }}@endif</li>@endforeach</ol></section>
      </div></div>
@endsection
