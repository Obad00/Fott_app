{{--
    Layout commun, fidèle aux écrans de la maquette (docs/maquette/ecrans).
    Variables (via @extends('layouts.app', [...])) :
      $bodyClass  « narrow » (client, public) ou « wide » (bureau), plus ex. « home »
      $brandHref  lien du logo (/ , /client, /coord)
      $back       URL du bouton retour, ou null
      $live       URL JSON de mise à jour automatique, ou null ; $liveVersion = version courante
    Sections : title, header (menu et « Sortir » du bureau), content.
    Sur téléphone, une barre d'onglets en bas remplace le menu du haut (partials/tabbar-client, office/_tabbar, partials/tabbar-payment).
--}}
@php
    $bodyClass ??= 'narrow';
    $brandHref ??= '/';
    $back ??= null;
    $live ??= null;
    // Barre d'onglets (téléphone) : espace client ou bureau, une fois connecté.
    $tabbar = match (true) {
        request()->is('client', 'client/*') && auth('client')->check() => 'partials.tabbar-client',
        request()->is('coord', 'coord/*') && auth('staff')->check() => 'office._tabbar',
        request()->is('paiement') => 'partials.tabbar-payment',
        default => null,
    };
@endphp
<!doctype html><html lang="fr"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover">
<title>@yield('title', 'FOTT')</title><meta name="theme-color" content="#0e2c52">
<meta name="csrf-token" content="{{ csrf_token() }}">
<link rel="manifest" href="/manifest.webmanifest">
<link rel="icon" type="image/png" href="/icons/favicon-48.png">
<link rel="apple-touch-icon" href="/icons/apple-touch-icon.png">
<link rel="preload" href="/fonts/sora.woff2" as="font" type="font/woff2" crossorigin>
<link rel="preload" href="/fonts/figtree.woff2" as="font" type="font/woff2" crossorigin>
@vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="{{ $bodyClass }}{{ $tabbar ? ' has-tabbar' : '' }}"@if ($live) data-live="{{ $live }}" data-v="{{ $liveVersion ?? '' }}" data-every="10"@endif>
<header class="top"><div class="top-in">
  @if ($back)<a class="back" href="{{ $back }}" aria-label="Retour"><x-icon name="back" :size="24" /></a>@endif
  <a class="brand" href="{{ $brandHref }}"><img src="/images/logo.png" alt="FOTT" width="480" height="149"></a>
  @yield('header')
</div></header>
<main>
@yield('content')
</main>
@if ($tabbar)
@include($tabbar)
@endif
<div id="net" class="net" hidden role="status"></div>
@if ($live)
<div id="live" class="live" hidden role="status"><x-icon name="refresh" :size="20" /><span>Du nouveau</span><button type="button" class="btn btn-sm btn-primary">Mettre à jour</button></div>
@endif
</body></html>
