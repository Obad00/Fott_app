{{--
    /coord/reglages — maquette bur_reglages (Administrateur seulement). Bloc « Branchements » retiré (V2).
    Ajouts V1 : règles booking_weeks_ahead / booking_cutoff_hours, retirer un jour fermé, modifier un compte
    (rôle, actif, mot de passe), lien vers le journal complet.
--}}
@php use App\Support\Dates; @endphp
@extends('layouts.app', ['bodyClass' => 'wide', 'brandHref' => '/coord'])

@section('title', 'Réglages · FOTT')

@section('header')
  @include('office._header')
@endsection

@section('content')
      @include('partials.flash')
      <div class="page-head"><div><p class="eyebrow">Administrateur</p><h1>Réglages</h1></div></div>
      <div class="cols"><div>
        <section class="card"><h2>Formules</h2><ul class="rows">@foreach ($plans as $plan)<li class="row r3">
          <div class="who"><b>{{ $plan->name }}</b><small>{{ $plan->quota_kg }} kg · {{ $plan->cycles_included }} passages par mois</small></div>
          <div class="what"><b>{{ money($plan->monthly_price) }} FCFA / mois</b><small>{{ money($plan->annual_price) }} FCFA / an</small></div>
          <div class="acts"><span class="pill {{ $plan->on_sale ? 'pill-ok' : 'pill-muted' }}">{{ $plan->on_sale ? 'En vente' : 'Plus en vente' }}</span></div>
          <details class="edit"><summary><x-icon name="gear" :size="18" /> Modifier</summary><form method="post" action="/coord/reglages/formule/{{ $plan->id }}" class="grid-form">@csrf
            <label>Nom<input name="name" value="{{ $plan->name }}" required maxlength="60"></label><label>Kilos par mois<input name="quota_kg" value="{{ $plan->quota_kg }}" inputmode="numeric" required></label>
            <label>Passages par mois<input name="cycles_included" value="{{ $plan->cycles_included }}" inputmode="numeric" required></label><label>Prix par mois (FCFA)<input name="monthly_price" value="{{ $plan->monthly_price }}" inputmode="numeric" required></label>
            <label>Prix par an (FCFA)<input name="annual_price" value="{{ $plan->annual_price }}" inputmode="numeric" required></label><label class="chk"><input type="checkbox" name="active" value="1" @checked($plan->on_sale)> En vente</label>
            <label>Motif<input name="reason" required></label><button class="btn btn-sm btn-dark" type="submit">Enregistrer</button></form></details></li>@endforeach</ul>
          <p class="fine">Prix annuel conseillé : 12 mois − {{ $settings['annual_discount_pct'] ?? 20 }} %. Un abonnement déjà payé garde son prix.</p></section>
        <section class="card"><h2>Règles</h2><form method="post" action="/coord/reglages/regles" class="grid-form">@csrf
          @foreach (['overage_price_per_kg' => 'Kilo supplémentaire (FCFA)', 'slot_capacity' => 'Collectes max. par créneau', 'annual_discount_pct' => 'Réduction annuelle (%)', 'return_hours' => 'Retour du linge (heures)', 'booking_weeks_ahead' => 'Collectes proposées (semaines)', 'booking_cutoff_hours' => 'Délai avant un créneau (heures)'] as $key => $label)<label>{{ $label }}<input name="{{ $key }}" inputmode="numeric" value="{{ $settings[$key] ?? '' }}" required></label>@endforeach
          <label>Numéro Wave / Orange Money<input name="payment_number" inputmode="tel" value="{{ phone_display($settings['payment_number'] ?? '') }}" required></label>
          <label>Téléphones FOTT (virgules)<input name="contact_phones" value="{{ collect($settings['contact_phones'] ?? [])->map(fn ($p) => phone_display($p))->implode(', ') }}" required></label>
          <label>WhatsApp FOTT (221…)<input name="contact_whatsapp" value="{{ $settings['contact_whatsapp'] ?? '' }}" required></label>
          <label>Motif<input name="reason" required></label><button class="btn btn-sm btn-dark" type="submit">Enregistrer</button></form></section>
      </div><div>
        <section class="card"><h2>Quartiers desservis</h2><ul class="chips">@foreach ($quartiers as $q)<li class="{{ $q->served ? '' : 'off' }}">{{ $q->name }}{{ $q->served ? '' : ' (retiré)' }}</li>@endforeach</ul>
          <details class="edit"><summary><x-icon name="gear" :size="18" /> Ajouter ou retirer un quartier</summary><form method="post" action="/coord/reglages/quartier" class="grid-form">@csrf<label>Quartier<input name="quartier" required></label>
            <label>Choix<select name="status" required aria-label="Choix"><option value="">Choisir</option><option value="desservi">Desservi</option><option value="retire">Retirer</option></select></label><label class="span2">Motif<input name="reason" required></label>
            <button class="btn btn-sm btn-dark" type="submit">Enregistrer</button></form></details></section>
        <section class="card"><h2>Blanchisseries</h2><ul class="rows">@foreach ($laundries as $l)<li class="row">
          <div class="who"><b>{{ $l->name }}</b><small>{{ $l->address }}@if ($l->phone) · {{ $l->phone_display }}@endif</small></div><div class="acts"><span class="pill {{ $l->active ? 'pill-ok' : 'pill-muted' }}">{{ $l->active ? 'Active' : 'Inactive' }}</span></div>
          <details class="edit"><summary><x-icon name="gear" :size="18" /> Modifier</summary><form method="post" action="/coord/reglages/blanchisserie/{{ $l->id }}" class="grid-form">@csrf
            <label>Nom<input name="name" value="{{ $l->name }}" required maxlength="80"></label><label>Téléphone<input name="phone" value="{{ $l->phone ? substr($l->phone, 3) : '' }}" inputmode="tel"></label>
            <label class="span2">Adresse<input name="address" value="{{ $l->address }}"></label><label class="chk"><input type="checkbox" name="active" value="1" @checked($l->active)> Active</label>
            <button class="btn btn-sm btn-dark" type="submit">Enregistrer</button></form></details></li>@endforeach</ul>
          <details class="edit"><summary><x-icon name="gear" :size="18" /> Ajouter une blanchisserie</summary><form method="post" action="/coord/reglages/blanchisserie" class="grid-form">@csrf
            <label>Nom<input name="name" required maxlength="80"></label><label>Téléphone<input name="phone" inputmode="tel"></label><label class="span2">Adresse<input name="address"></label><button class="btn btn-sm btn-dark" type="submit">Ajouter</button></form></details></section>
        <section class="card"><h2>Jours sans collecte</h2>@if ($closedDays->isEmpty())<p class="fine">Aucun pour le moment.</p>@else<ul class="rows">@foreach ($closedDays as $d)<li class="row"><div class="who"><b>{{ Dates::long($d->date) }}</b><small>{{ $d->reason }}</small></div><div class="acts"><form method="post" action="/coord/reglages/jour/{{ $d->id }}/supprimer" class="inl" data-confirm="Rouvrir ce jour aux collectes ?">@csrf<button class="btn btn-sm btn-ghost" type="submit">Retirer</button></form></div></li>@endforeach</ul>@endif
          <details class="edit"><summary><x-icon name="gear" :size="18" /> Ajouter un jour</summary><form method="post" action="/coord/reglages/jour" class="grid-form">@csrf<label>Date<input type="date" name="date" required min="{{ today()->toDateString() }}"></label><label>Raison<input name="reason" placeholder="Ex. Tabaski"></label><button class="btn btn-sm btn-dark" type="submit">Ajouter</button></form></details></section>
        <section class="card"><h2>Équipe du bureau</h2><ul class="rows">@foreach ($team as $member)<li class="row"><div class="who"><b>{{ $member->name }}</b><small>{{ $member->role->label() }} · {{ $member->phone_display }}{{ $member->active ? '' : ' · désactivé' }}</small></div>
          <details class="edit"><summary><x-icon name="gear" :size="18" /> Modifier</summary><form method="post" action="/coord/reglages/equipe/{{ $member->id }}" class="grid-form">@csrf
            <label>Rôle<select name="role" required>@foreach (\App\Enums\StaffRole::cases() as $r)<option value="{{ $r->value }}" @selected($member->role === $r)>{{ $r->label() }}</option>@endforeach</select></label>
            <label class="chk"><input type="checkbox" name="active" value="1" @checked($member->active)> Actif</label>
            <label>Nouveau mot de passe (10 caractères min., facultatif)<input name="password" type="password" minlength="10" autocomplete="new-password"></label>
            <label>Motif (rôle ou désactivation)<input name="reason"></label><button class="btn btn-sm btn-dark" type="submit">Enregistrer</button></form></details></li>@endforeach</ul>
          <details class="edit"><summary><x-icon name="gear" :size="18" /> Ajouter une personne</summary><form method="post" action="/coord/reglages/equipe" class="grid-form">@csrf<label>Prénom et nom<input name="name" required></label><label>Téléphone<input name="phone" required inputmode="tel"></label>
            <label>Rôle<select name="role" required aria-label="Rôle"><option value="">Choisir</option><option value="coordinateur">Coordinateur</option><option value="admin">Administrateur</option></select></label><label>Mot de passe (10 caractères min.)<input name="password" type="password" required minlength="10" autocomplete="new-password"></label>
            <button class="btn btn-sm btn-dark" type="submit">Créer le compte</button></form></details></section>
      </div></div>
      <section class="card"><h2>Journal des actions sensibles</h2><div class="table"><table><thead><tr><th>Quand</th><th>Action</th><th>Par</th><th>Motif</th></tr></thead><tbody>
        @foreach ($logs as $log)<tr><td class="nw">{{ Dates::when($log->created_at) }}</td><td><b>{{ $log->action }}</b></td><td>{{ $log->actorName() }}</td><td>{{ $log->reason }}</td></tr>@endforeach</tbody></table></div><p class="fine"><a href="/coord/journal">Voir tout le journal</a></p></section>
@endsection
