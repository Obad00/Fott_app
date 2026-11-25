{{-- « Quand passer ? » Maquette : cli_collecte.html. Seuls les créneaux possibles sont proposés (voir PickupSlots). --}}
@extends('layouts.app', ['bodyClass' => 'narrow', 'brandHref' => '/client', 'back' => '/client'])

@section('title', 'Quand passer ? · FOTT')

@section('content')
      <section class="sheet">
        <p class="eyebrow">Collecte</p>
        <h1>Quand passer chez vous ?</h1>
        @include('partials.flash')
@if (! $mainDays)
        <div class="note warn"><x-icon name="calendar" /><p>{{ $noSlotReason }}@if ($contactPhone) Appelez le {{ phone_display($contactPhone) }}.@endif</p></div>
@else
        @php $checked = old('when', $mainDays[0]['date']->toDateString().'|'.$mainDays[0]['slots'][0]->value); @endphp
        <form method="post" action="/client/collecte" class="form">@csrf
          @foreach ($mainDays as $day)@include('client._day')@endforeach
          @if ($otherDays)<details class="more"><summary><x-icon name="calendar" :size="20" /> Autres dates</summary>@foreach ($otherDays as $day)@include('client._day')@endforeach</details>@endif
          <p class="addr"><x-icon name="pin" :size="20" /><span>Chez vous : {{ $client->address }}, {{ $client->quartier?->name }} · <a href="/client#infos">modifier</a></span></p>
          <button class="btn btn-primary btn-xl" type="submit"><x-icon name="check" /><span>Valider</span></button>
        </form>
@endif
      </section>
@endsection
