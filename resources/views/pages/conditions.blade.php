{{-- La maquette n'a pas de page « Conditions » : texte à fournir par FOTT (voir docs/ecarts-maquette.md). --}}
@extends('layouts.app', ['bodyClass' => 'narrow', 'brandHref' => '/', 'back' => '/'])

@section('title', 'Conditions · FOTT')

@section('content')
      <section class="sheet">
        <p class="eyebrow">FOTT</p>
        <h1>Conditions</h1>
        <p>Les conditions de FOTT sont en cours de rédaction.</p>
        @if ($mainPhone)<p class="muted">Une question ? Appelez le <a href="{{ phone_tel($mainPhone) }}">{{ phone_display($mainPhone) }}</a>.</p>@endif
      </section>
@endsection
