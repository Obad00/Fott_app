{{-- /coord/clients — maquette bur_clients. Onglet « J’ai payé · à vérifier » retiré (V2). --}}
@php use App\Support\Dates; @endphp
@extends('layouts.app', ['bodyClass' => 'wide', 'brandHref' => '/coord'])

@section('title', 'Clients · FOTT')

@section('header')
  @include('office._header')
@endsection

@section('content')
      @include('partials.flash')
      <div class="page-head"><div><p class="eyebrow">{{ $clients->count() }} client{{ $clients->count() > 1 ? 's' : '' }}</p><h1>Clients</h1></div>
        <form method="get" class="inl search"><input type="hidden" name="vue" value="{{ $view }}">@if ($partner)<input type="hidden" name="partenaire" value="{{ $partner->id }}">@endif<input name="q" value="{{ $q }}" placeholder="Nom, téléphone, quartier, code partenaire" aria-label="Rechercher"><button class="btn btn-sm btn-dark" type="submit">Chercher</button></form></div>
      <nav class="tabs-sub">@foreach (\App\Http\Controllers\Office\ClientController::VIEWS as $key => $label)<a href="/coord/clients?vue={{ $key }}{{ $partner ? '&partenaire='.$partner->id : '' }}" class="{{ $view === $key ? 'on' : '' }}">{{ $label }}</a>@endforeach</nav>
@if ($partner)
      <p class="fine">Clients amenés par <b>{{ $partner->name }}</b> (code {{ $partner->code }}) · <a href="/coord/clients?vue={{ $view }}">voir tous les clients</a></p>
@endif
@if ($clients->isEmpty())
      <section class="card state ok"><x-icon name="user" :size="28" /><div><h2>Aucun client</h2><p>Rien ne correspond à cette liste.</p></div></section>
@else
      <div class="table"><table><thead><tr><th>Client</th><th>Téléphone</th><th>Formule</th><th>Statut</th><th>Payé jusqu’au</th></tr></thead><tbody>
      @foreach ($clients as $c)@php $sub = $c->subscriptions->sortByDesc('id')->first(); $paid = $c->subscriptions->where('status', \App\Enums\SubscriptionStatus::Active)->max('ends_on'); @endphp<tr><td><a href="/coord/client/{{ $c->id }}"><b>{{ $c->name }}</b></a><small>{{ $c->quartier?->name }}@if ($c->partner) · via {{ $c->partner->code }}@endif</small></td><td class="nw" data-label="Téléphone">{{ $c->phone_display }}</td>
        <td data-label="Formule">{{ $sub?->plan->name ?? '—' }}<small>{{ $sub?->periodicity->value }}</small></td><td data-label="Statut">@include('office._status_pill', ['status' => $sub?->status])</td><td class="nw" data-label="Payé jusqu’au">{{ $paid ? Dates::short(\Illuminate\Support\Carbon::parse(substr((string) $paid, 0, 10))) : '—' }}</td></tr>@endforeach
      </tbody></table></div>
@endif
@endsection
