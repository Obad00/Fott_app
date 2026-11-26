{{--
    /coord/cycle/{id} — maquette bur_passage. Ajouts V1 : « Peser », « Étape suivante », encaissement et écart
    du dépassement, problèmes du passage, case « Rendre le passage au client » lors d'une annulation.
--}}
@php use App\Enums\CycleStep; use App\Enums\PaymentStatus; use App\Support\Dates; @endphp
@extends('layouts.app', ['bodyClass' => 'wide', 'brandHref' => '/coord'])

@section('title', 'Passage '.$cycle->reference.' · FOTT')

@section('header')
  @include('office._header')
@endsection

@section('content')
      @include('partials.flash')
      <a class="backlink" href="/coord/suivi"><x-icon name="back" :size="18" /> Suivi</a>
      <div class="page-head"><div><p class="eyebrow">{{ $cycle->reference }}</p><h1>{{ $cycle->client->name }}</h1></div><span class="pill {{ $cycle->step->pill() }}"><x-icon :name="$cycle->step->icon()" :size="16" />{{ $cycle->step->label() }}</span></div>
      <div class="cols"><div>
        <section class="card"><h2>Infos</h2>
          <p><x-icon name="phone" :size="18" /> <a href="{{ phone_tel($cycle->client->phone) }}">{{ $cycle->client->phone_display }}</a>@if (Route::has('coord.client')) · <a href="/coord/client/{{ $cycle->client_id }}">Fiche client</a>@endif</p>
          <p><x-icon name="pin" :size="18" /> {{ $cycle->client->address }}, {{ $cycle->client->quartier?->name }}@if ($cycle->client->lat) · position GPS enregistrée @endif</p>
          <p><x-icon name="calendar" :size="18" /> Collecte {{ Dates::long($cycle->pickup_date) }}, {{ $cycle->slot->hours() }}</p>
          <p><x-icon name="scale" :size="18" /> Poids : <b>{{ $cycle->weight_kg !== null ? $cycle->weight_kg.' kg' : '—' }}</b>@if ($cycle->weighed_kg !== null && $cycle->weighed_kg !== $cycle->weight_kg) (pesé {{ $cycle->weighed_kg }} kg)@endif · forfait {{ $cycle->subscription->plan->name }} ({{ $cycle->subscription->quota_kg }} kg)</p>
          @if ($cycle->laundry)<p><x-icon name="washer" :size="18" /> {{ $cycle->laundry->name }}</p>@endif
          <p><x-icon name="truck" :size="18" /> Livreur : @if ($cycle->step->isOpen())<form method="post" action="/coord/cycle/{{ $cycle->id }}/livreur" class="inl">@csrf<select name="livreur_id" required aria-label="Livreur"><option value="">Choisir le livreur</option>@foreach ($couriers as $c)<option value="{{ $c->id }}" @selected($cycle->courier_id === $c->id)>{{ $c->name }}</option>@endforeach</select><button class="btn btn-sm btn-dark" type="submit">OK</button></form>@else{{ $cycle->courier?->name ?? '—' }}@endif</p>
        </section>
@if ($cycle->step === CycleStep::Planned)
        <section class="card"><h2>Peser le linge</h2><p class="fine">Reste {{ $remaining }} kg dans le forfait de la période. Au-delà : {{ money($cycle->overage_price_per_kg ?? app(\App\Support\Settings::class)->int('overage_price_per_kg', 1000)) }} FCFA le kilo, avec l’accord du client.</p>
          @include('office._weigh', ['action' => '/coord/cycle/'.$cycle->id.'/pesee', 'value' => null, 'withReason' => false])</section>
@elseif (in_array($cycle->step, [CycleStep::PickedUp, CycleStep::AtLaundry, CycleStep::OutForDelivery], true))
        <section class="card"><h2>Étape suivante</h2><form method="post" action="/coord/cycle/{{ $cycle->id }}/etape" class="inl">@csrf<input type="hidden" name="from" value="{{ $cycle->step->value }}">
          @if ($cycle->step === CycleStep::PickedUp && $laundries->count() > 1)<select name="laundry_id" required aria-label="Blanchisserie"><option value="">Blanchisserie…</option>@foreach ($laundries as $l)<option value="{{ $l->id }}">{{ $l->name }}</option>@endforeach</select>@endif
          <button class="btn btn-sm btn-primary" type="submit">{{ match ($cycle->step->next()) { CycleStep::AtLaundry => 'Passer au lavage', CycleStep::OutForDelivery => 'Mettre en route', default => 'Déposé chez le client' } }}</button></form></section>
@elseif ($cycle->step === CycleStep::DroppedOff && $cycle->call_result !== \App\Enums\CallResult::Disputed)
        <section class="card"><h2>Confirmer la livraison par appel</h2><form method="post" action="/coord/cycle/{{ $cycle->id }}/appel" class="inl">@csrf<input name="note" placeholder="Note (facultatif)" aria-label="Note">
          <button class="btn btn-sm btn-primary" name="outcome" value="confirme" type="submit">Confirmé</button><button class="btn btn-sm btn-ghost" name="outcome" value="pas_de_reponse" type="submit">Pas de réponse</button><button class="btn btn-sm btn-bad" name="outcome" value="conteste" type="submit">Il conteste</button></form></section>
@endif
@if ($cycle->overage_kg > 0 || $payments->isNotEmpty())
        <section class="card"><h2>Dépassement</h2><ul class="rows">
          <li class="row"><div class="who"><b>{{ $cycle->overage_kg }} kg</b><small>@if ($cycle->overage_accepted === true)Accord du client · {{ money($cycle->overageAmount()) }} FCFA @elseif ($cycle->overage_accepted === false)Refusé par le client @else Aucun dépassement facturé @endif</small></div></li>
          @foreach ($payments as $p)<li class="row"><div class="who"><b>{{ money($p->amount) }} FCFA</b><small>{{ $p->reference }} · {{ $p->status->label() }}@if ($p->status === PaymentStatus::Received) · {{ $p->method?->label() }}@endif</small></div>
            @if ($p->status === PaymentStatus::Due)<div class="acts"><form method="post" action="/coord/paiement/{{ $p->id }}/recu" class="inl">@csrf<input name="amount" value="{{ $p->amount }}" inputmode="numeric" required aria-label="Montant reçu (FCFA)"><select name="method" required aria-label="Moyen de paiement">@foreach ($methods as $m)<option value="{{ $m->value }}">{{ $m->label() }}</option>@endforeach</select><input name="reference" placeholder="Réf. (facultatif)" aria-label="Référence" maxlength="80"><button class="btn btn-sm btn-primary" type="submit">Reçu</button></form></div>@endif</li>@endforeach
        </ul>@if ($gap !== null)<div class="note warn"><x-icon name="alert" /><p>Écart : {{ money(abs($gap)) }} FCFA {{ $gap > 0 ? 'reçus en trop' : 'manquants' }}. Rien n’est remboursé ni facturé automatiquement.</p></div>@endif</section>
@endif
@if ($incidents->isNotEmpty())
        <section class="card"><h2>Problèmes</h2><ul class="rows">@foreach ($incidents as $incident)<li class="row"><div class="who"><b>{{ $incident->category->label() }}</b><small>{{ $incident->status->label() }} · {{ Dates::when($incident->created_at) }}@if ($incident->description) · {{ $incident->description }}@endif @if ($incident->resolution) · {{ $incident->resolution }}@endif</small></div>
          @if ($incident->status === \App\Enums\IncidentStatus::Open)<div class="acts"><form method="post" action="/coord/incident/{{ $incident->id }}/resoudre" class="inl">@csrf
            @if ($incident->category === \App\Enums\IncidentCategory::Refused)<select name="choice" required aria-label="Suite donnée au dépassement"><option value="">Que décide-t-on ?</option>@foreach (\App\Actions\ResolveIncident::CHOICES as $value => $label)<option value="{{ $value }}">{{ $label }}</option>@endforeach</select>@endif
            <input name="resolution" placeholder="Ce qui a été fait" required aria-label="Résolution"><button class="btn btn-sm btn-primary" type="submit">Résolu</button></form></div>@endif</li>@endforeach</ul></section>
@endif
      </div><div>
        <section class="card"><h2>Historique</h2><ol class="log">@foreach ($logs as $log)<li><b>{{ $log->action }}</b> · {{ Dates::when($log->created_at) }} · {{ $log->actorName() }}@if ($log->reason)<br>{{ $log->reason }}@endif</li>@endforeach</ol></section>
@if ($cycle->weighed_kg !== null || $cycle->weight_kg !== null)
        <section class="card"><h2>Corriger le poids</h2>@include('office._weigh', ['action' => '/coord/cycle/'.$cycle->id.'/poids', 'withReason' => true, 'value' => $cycle->weighed_kg ?? $cycle->weight_kg])</section>
@endif
        <section class="card"><h2>Changer l’étape à la main</h2><p class="fine">En cas d’erreur seulement. Motif obligatoire, journalisé.</p><form method="post" action="/coord/cycle/{{ $cycle->id }}/statut" class="inl">@csrf
          <select name="status" required aria-label="Nouvelle étape"><option value="">Choisir</option>@foreach (CycleStep::cases() as $s)@if ($s !== $cycle->step)<option value="{{ $s->value }}">{{ $s->label() }}</option>@endif @endforeach</select><input name="reason" placeholder="Motif" required aria-label="Motif">
          @if ($cycle->picked_up_at || $cycle->weighed_kg !== null)<label class="muted small"><input type="checkbox" name="return_passage" value="1"> Si annulé : rendre le passage au client</label>@endif
          <button class="btn btn-sm btn-ghost" type="submit">Changer</button></form></section>
      </div></div>
@endsection
