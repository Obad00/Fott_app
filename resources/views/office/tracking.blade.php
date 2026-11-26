{{--
    /coord/suivi — maquette bur_suivi. Ajouts V1 (le bureau fait avancer le linge) :
    colonne « Peser » pour une collecte prévue, « Étape suivante » par ligne et pour la sélection.
--}}
@php use App\Enums\CycleStep; use App\Support\Dates; @endphp
@extends('layouts.app', ['bodyClass' => 'wide', 'brandHref' => '/coord'])

@section('title', 'Suivi · FOTT')

@section('header')
  @include('office._header')
@endsection

@section('content')
      @include('partials.flash')
      <div class="page-head"><div><p class="eyebrow">Linge</p><h1>Suivi</h1></div></div>
      <nav class="tabs-sub"><a href="/coord/suivi" class="{{ $step ? '' : 'on' }}">En cours</a>@foreach ([['planifie', 'Collecte prévue'], ['recupere', 'Linge récupéré'], ['blanchisserie', 'Au lavage'], ['en_route', 'En route'], ['remis', 'Livré, à confirmer'], ['livre', 'Livré'], ['annule', 'Annulés']] as [$tabValue, $tabLabel])<a href="/coord/suivi?etape={{ $tabValue }}" class="{{ $step?->value === $tabValue ? 'on' : '' }}">{{ $tabLabel }}</a>@endforeach</nav>
@if ($cycles->isEmpty())
      <section class="card state ok"><x-icon name="check" :size="28" /><div><h2>Aucun linge ici</h2><p>Cette liste est vide pour le moment.</p></div></section>
@else
      <form method="post" action="/coord/suivi/etape" id="grp" class="inl assign-all">@csrf
        <span class="muted">Sélection :</span>
        @if ($laundries->count() > 1)<select name="laundry_id" aria-label="Blanchisserie (passage au lavage)"><option value="">Blanchisserie…</option>@foreach ($laundries as $l)<option value="{{ $l->id }}">{{ $l->name }}</option>@endforeach</select>@endif
        <button class="btn btn-sm btn-primary" type="submit"><x-icon name="check" :size="18" /> Étape suivante pour la sélection</button></form>
      <div class="table"><table><thead><tr><th></th><th>Client</th><th>Collecte</th><th>Étape</th><th>Livreur</th><th>Poids</th><th></th></tr></thead><tbody>
      @foreach ($cycles as $cycle)<tr>
        <td>@if (in_array($cycle->step, [CycleStep::PickedUp, CycleStep::AtLaundry, CycleStep::OutForDelivery], true))<input type="checkbox" form="grp" name="items[{{ $cycle->id }}]" value="{{ $cycle->step->value }}" aria-label="Sélectionner {{ $cycle->reference }}">@endif</td>
        <td><a href="/coord/cycle/{{ $cycle->id }}"><b>{{ $cycle->client->name }}</b></a><small>{{ $cycle->client->quartier?->name }} · {{ $cycle->reference }}</small></td>
        <td data-label="Collecte">{{ Dates::short($cycle->pickup_date) }}<small>{{ $cycle->slot->label() }}</small></td>
        <td data-label="Étape"><span class="pill {{ $cycle->step->pill() }}"><x-icon :name="$cycle->step->icon()" :size="16" />{{ $cycle->step->label() }}</span></td>
        <td data-label="Livreur">@if ($cycle->step->isOpen())<form method="post" action="/coord/cycle/{{ $cycle->id }}/livreur" class="inl">@csrf<select name="livreur_id" required aria-label="Livreur"><option value="">Choisir le livreur</option>@foreach ($couriers as $c)<option value="{{ $c->id }}" @selected($cycle->courier_id === $c->id)>{{ $c->name }}</option>@endforeach</select><button class="btn btn-sm btn-dark" type="submit">OK</button></form>@else{{ $cycle->courier?->name ?? '—' }}@endif</td>
        <td data-label="Poids">@if ($cycle->step === CycleStep::Planned)@include('office._weigh', ['action' => '/coord/cycle/'.$cycle->id.'/pesee', 'value' => null, 'withReason' => false])@else{{ $cycle->weight_kg !== null ? $cycle->weight_kg.' kg' : '—' }}@endif</td>
        <td>@if (in_array($cycle->step, [CycleStep::PickedUp, CycleStep::AtLaundry, CycleStep::OutForDelivery], true))<form method="post" action="/coord/cycle/{{ $cycle->id }}/etape" class="inl">@csrf<input type="hidden" name="from" value="{{ $cycle->step->value }}"><button class="btn btn-sm btn-soft" type="submit">Étape suivante</button></form>@endif <a href="/coord/cycle/{{ $cycle->id }}">Détail</a></td></tr>@endforeach
      </tbody></table></div>
@endif
@endsection
