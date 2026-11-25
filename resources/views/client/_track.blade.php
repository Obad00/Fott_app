{{-- Suivi du linge en 5 étapes. Maquette : cli_prevue, cli_recupere, cli_lavage, cli_route, cli_depose, cli_livre. --}}
@php
    use App\Enums\CycleStep;
    use App\Support\Dates;

    $step = $cycle->step;
    // Position de l'étape en cours dans les 5 étapes montrées au client (5 = tout est fait).
    $current = match ($step) {
        CycleStep::Planned => 0,
        CycleStep::PickedUp => 1,
        CycleStep::AtLaundry => 2,
        CycleStep::OutForDelivery => 3,
        CycleStep::DroppedOff => 4,
        default => 5,
    };
    [$nowIcon, $nowText] = match ($step) {
        CycleStep::Planned => ['calendar', 'Nous venons chercher votre linge'],
        CycleStep::PickedUp => ['bag', 'Votre linge est avec nous'],
        CycleStep::AtLaundry => ['washer', 'Votre linge est lavé et repassé'],
        CycleStep::OutForDelivery => ['truck', 'Votre linge arrive chez vous'],
        CycleStep::DroppedOff => ['phone', 'Votre linge est déposé chez vous'],
        default => ['check', 'Votre linge est livré'],
    };
    $steps = [
        ['calendar', 'Collecte prévue', Dates::short($cycle->pickup_date).' · '.$cycle->slot->hours()],
        ['bag', 'Linge récupéré', $cycle->picked_up_at ? Dates::when($cycle->picked_up_at).($cycle->weight_kg !== null ? ' · '.$cycle->weight_kg.' kg' : '') : null],
        ['washer', 'Au lavage', $cycle->at_laundry_at ? Dates::when($cycle->at_laundry_at) : null],
        ['truck', 'En route', $cycle->out_for_delivery_at ? Dates::when($cycle->out_for_delivery_at) : null],
        ['home', 'Livré', $step === CycleStep::DroppedOff ? 'FOTT vous appelle pour confirmer' : ($cycle->delivered_at ? Dates::when($cycle->delivered_at) : null)],
    ];
    $canCancel = $step === CycleStep::Planned && $cycle->slot->startsAt($cycle->pickup_date)->isFuture();
@endphp
      <section class="card track-card {{ $current === 5 ? 'is-done' : '' }}">
      <div class="tc-head"><p class="eyebrow">Mon linge</p><span class="ref">{{ $cycle->reference }}</span></div>
      <p class="now"><x-icon :name="$nowIcon" :size="26" /><b>{{ $nowText }}</b></p>
      <ol class="track">@foreach ($steps as $i => [$icon, $label, $small])@php $state = $i < $current ? 'done' : ($i === $current ? 'now' : 'todo'); @endphp<li class="{{ $state }}"><span class="dot"><x-icon :name="$state === 'done' ? 'check' : $icon" :size="18" /></span><span class="t"><b>{{ $label }}</b>@if ($state !== 'todo' && $small)<small>{{ $small }}</small>@endif</span></li>@endforeach</ol>
@if ($canCancel)
      {{-- Écart V1 : la maquette disait « Elle compte quand même dans vos passages du mois ». Règle V1 : le passage est rendu. --}}
      <form method="post" action="/client/annuler/{{ $cycle->id }}" data-confirm="Annuler cette collecte ? Votre passage vous sera rendu.">@csrf<button type="submit" class="link small">Annuler cette collecte</button></form>
@endif
    </section>
